<?php

namespace Tests\Feature;

use App\Domain\Orders\BuildUpiPaymentQr;
use App\Domain\Restaurants\RestaurantRole;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\RestaurantOrder;
use App\Models\RestaurantPlan;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantUpiCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_upi_uri_uses_rfc3986_and_server_formatted_paise(): void
    {
        $payment = app(BuildUpiPaymentQr::class)('harbor@okaxis', 'Harbor Restaurant', 45050, '01JQ3Z8M5B7V6Y2K8N4P0X1C9D');
        parse_str((string) parse_url($payment['uri'], PHP_URL_QUERY), $parameters);

        $this->assertSame('upi://pay', strtok($payment['uri'], '?'));
        $this->assertSame([
            'pa' => 'harbor@okaxis',
            'pn' => 'Harbor Restaurant',
            'am' => '450.50',
            'cu' => 'INR',
            'tn' => 'Order #01JQ3Z8M5B7V6Y2K8N4P0X1C9D',
            'tr' => '01JQ3Z8M5B7V6Y2K8N4P0X1C9D',
        ], $parameters);
        $this->assertStringContainsString('pn=Harbor%20Restaurant', $payment['uri']);
        $this->assertStringStartsWith('<?xml', $payment['svg']);
        $this->assertStringContainsString('<svg', $payment['svg']);
    }

    public function test_customer_order_uses_a_server_calculated_upi_total_and_snapshots_merchant_settings(): void
    {
        [$restaurant, $menu, $table, $dish] = $this->restaurantWithOrdering();
        $this->assertTrue($restaurant->serviceFeatureEnabled('guest_ordering'));
        $restaurant->forceFill(['upi_vpa' => 'harbor@okaxis', 'upi_payment_validity_minutes' => 20])->save();
        $requestToken = Str::random(64);

        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken) + [
            'amount_minor' => 1,
            'upi_vpa' => 'attacker@upi',
        ])->assertRedirect('/o/'.$requestToken)->assertSessionHasNoErrors();

        $order = RestaurantOrder::query()->with('lines')->sole();
        $this->assertSame('upi', $order->payment_method);
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('harbor@okaxis', $order->upi_vpa_snapshot);
        $this->assertSame($restaurant->name, $order->upi_payee_name_snapshot);
        $this->assertSame(45000, $order->grand_total_minor);
        $this->assertTrue($order->payment_due_at->between(now()->addMinutes(19), now()->addMinutes(21)));

        $restaurant->forceFill(['upi_vpa' => 'changed@okaxis', 'name' => 'Changed Restaurant'])->save();
        $this->get('/o/'.$requestToken)->assertOk()
            ->assertSee('Complete your UPI payment')
            ->assertSee('Scan to pay ₹450.00')
            ->assertSee('harbor@okaxis')
            ->assertSee('Download payment QR (SVG)')
            ->assertSee(route('guest-orders.payment-qr', $requestToken), false)
            ->assertDontSee('changed@okaxis')
            ->assertDontSee('Your order is with the team');

        $qr = $this->get(route('guest-orders.payment-qr', $requestToken))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('<svg', $qr->getContent());

        $this->get(route('guest-orders.payment-qr', $requestToken).'?download=1')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="tableleaf-order-'.$order->order_number.'-upi.svg"');
    }

    public function test_qr_is_hidden_after_expiry_and_order_can_still_be_confirmed_by_staff(): void
    {
        [$restaurant, $menu, $table, $dish, $owner] = $this->restaurantWithOrdering(withOwner: true);
        $restaurant->forceFill(['upi_vpa' => 'harbor@okaxis', 'upi_payment_validity_minutes' => 1])->save();
        $requestToken = Str::random(64);
        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);
        $order = RestaurantOrder::query()->sole();
        $order->forceFill(['payment_due_at' => now()->subSecond()])->save();

        $this->get('/o/'.$requestToken)->assertOk()
            ->assertSee('Payment window ended')
            ->assertDontSee(route('guest-orders.payment-qr', $requestToken), false);
        $this->get(route('guest-orders.payment-qr', $requestToken))->assertStatus(410);

        $this->actingAs($owner, 'web')->get(route('restaurant-orders.payments', $restaurant->slug))
            ->assertOk()
            ->assertSee('Payment window ended')
            ->assertSee('Confirm payment received');
        $this->post(route('restaurant-orders.payments.update', [$restaurant->slug, $order->id]), [
            'payment_status' => 'failed',
        ])->assertRedirect(route('restaurant-orders.payments', $restaurant->slug));
        $this->assertSame('failed', $order->fresh()->payment_status);

        $this->post(route('restaurant-orders.payments.update', [$restaurant->slug, $order->id]), [
            'payment_status' => 'paid',
            'payment_reference' => 'UPI123456789',
        ])->assertRedirect(route('restaurant-orders.payments', $restaurant->slug));

        $order = $order->fresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame($owner->id, $order->payment_confirmed_by_user_id);
        $this->assertSame('UPI123456789', $order->payment_reference);
        $this->assertNotNull($order->payment_confirmed_at);
        $this->actingAs($owner, 'web')->post(route('restaurant-orders.payments.update', [$restaurant->slug, $order->id]), [
            'payment_status' => 'failed',
        ])->assertStatus(409);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertDatabaseHas('restaurant_audit_entries', [
            'restaurant_id' => $restaurant->id,
            'actor_id' => $owner->id,
            'action' => 'order.payment_confirmed',
        ]);
        $this->get('/o/'.$requestToken)->assertOk()
            ->assertSee('Payment confirmed')
            ->assertSee('UPI123456789')
            ->assertDontSee('Download payment QR (SVG)');
    }

    public function test_unpaid_upi_order_is_hidden_from_kitchen_and_cannot_be_advanced(): void
    {
        [$restaurant, $menu, $table, $dish, $owner] = $this->restaurantWithOrdering(withOwner: true, kitchenEnabled: true);
        $restaurant->forceFill(['upi_vpa' => 'harbor@okaxis'])->save();
        $requestToken = Str::random(64);
        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);
        $order = RestaurantOrder::query()->with('lines')->sole();
        $line = $order->lines->sole();

        $this->actingAs($owner, 'web')->get(route('restaurant-orders.kitchen', $restaurant->slug))
            ->assertOk()
            ->assertDontSee($order->order_number)
            ->assertSee('Ready for the next order');
        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), [
            'status' => 'preparing',
        ])->assertStatus(409);
    }

    public function test_zero_total_order_does_not_start_a_zero_amount_upi_payment(): void
    {
        [$restaurant, $menu, $table, $dish] = $this->restaurantWithOrdering('free-upi');
        $restaurant->forceFill(['upi_vpa' => 'harbor@okaxis'])->save();
        $dish->update(['price_minor' => 0]);
        $requestToken = Str::random(64);

        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);

        $order = RestaurantOrder::query()->sole();
        $this->assertSame(0, $order->grand_total_minor);
        $this->assertSame('at_restaurant', $order->payment_method);
        $this->assertSame('not_required', $order->payment_status);
        $this->get('/o/'.$requestToken)->assertOk()->assertSee('Your order is with the team');
    }

    public function test_payment_review_is_restricted_to_the_restaurants_own_managers(): void
    {
        [$firstRestaurant, $firstMenu, $firstTable, $firstDish, $firstOwner] = $this->restaurantWithOrdering('first-upi', withOwner: true);
        [$secondRestaurant, $secondMenu, $secondTable, $secondDish, $secondOwner] = $this->restaurantWithOrdering('second-upi', withOwner: true);
        $firstRestaurant->forceFill(['upi_vpa' => 'first@okaxis'])->save();
        $secondRestaurant->forceFill(['upi_vpa' => 'second@okaxis'])->save();
        $secondToken = Str::random(64);
        $this->post(route('guest-orders.store', $secondRestaurant->slug), $this->orderInput($secondMenu, $secondTable, $secondDish, $secondToken))
            ->assertRedirect('/o/'.$secondToken);
        $secondOrder = RestaurantOrder::query()->sole();

        $this->actingAs($firstOwner, 'web')->get(route('restaurant-orders.payments', $secondRestaurant->slug))->assertNotFound();
        $this->post(route('restaurant-orders.payments.update', [$secondRestaurant->slug, $secondOrder->id]), [
            'payment_status' => 'paid',
        ])->assertNotFound();

        $menuEditor = User::factory()->create();
        $secondRestaurant->users()->attach($menuEditor, ['role' => RestaurantRole::MenuEditor->value]);
        $this->actingAs($menuEditor, 'web')->get(route('restaurant-orders.payments', $secondRestaurant->slug))->assertForbidden();
    }

    public function test_order_without_a_upi_id_keeps_existing_pay_at_restaurant_behavior(): void
    {
        [$restaurant, $menu, $table, $dish] = $this->restaurantWithOrdering();
        $requestToken = Str::random(64);

        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);

        $order = RestaurantOrder::query()->sole();
        $this->assertSame('at_restaurant', $order->payment_method);
        $this->assertSame('not_required', $order->payment_status);
        $this->assertNull($order->upi_vpa_snapshot);
        $this->assertNull($order->payment_due_at);
        $this->get('/o/'.$requestToken)->assertOk()->assertSee('Your order is with the team');
    }

    /** @return array{Restaurant, Menu, RestaurantTable, MenuItem, ?User} */
    private function restaurantWithOrdering(
        string $slug = 'harbor-upi',
        bool $withOwner = false,
        bool $kitchenEnabled = false,
    ): array {
        $features = [
            'table_management' => true,
            'guest_ordering' => true,
            'kitchen_display' => $kitchenEnabled,
        ];
        $plan = RestaurantPlan::factory()->create(['features' => $features]);
        $restaurant = Restaurant::create(['name' => 'Harbor Restaurant', 'slug' => $slug, 'published_at' => now()]);
        $restaurant->plan()->associate($plan);
        $restaurant->restaurant_plan_snapshot = $plan->assignmentSnapshot();
        $restaurant->feature_preferences = $features;
        $restaurant->save();
        $menu = $restaurant->defaultMenu;
        $table = $restaurant->tables()->create(['name' => 'Patio 4']);
        $category = $menu->categories()->create(['name' => 'Plates']);
        $dish = $restaurant->items()->create([
            'menu_category_id' => $category->id,
            'name' => 'Grilled fish',
            'price_minor' => 45000,
            'available' => true,
        ]);
        $owner = null;
        if ($withOwner) {
            $owner = User::factory()->create();
            $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);
        }

        return [$restaurant->fresh(), $menu, $table, $dish, $owner];
    }

    /** @return array<string, mixed> */
    private function orderInput(Menu $menu, RestaurantTable $table, MenuItem $dish, string $requestToken): array
    {
        return [
            'menu_id' => $menu->id,
            'table_key' => $table->public_key,
            'request_token' => $requestToken,
            'items' => [[
                'public_id' => $dish->public_id,
                'quantity' => 1,
            ]],
        ];
    }
}
