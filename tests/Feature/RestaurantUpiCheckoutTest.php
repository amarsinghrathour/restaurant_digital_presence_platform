<?php

namespace Tests\Feature;

use App\Domain\Orders\BuildUpiPaymentQr;
use App\Domain\Restaurants\RestaurantRole;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Restaurant;
use App\Models\RestaurantOrder;
use App\Models\RestaurantPlan;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
        $this->assertSame('at_restaurant', $order->payment_method);
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertMatchesRegularExpression('/\AHR-\d{2}-\d{2}-000001\z/', $order->display_number);
        $this->assertSame('harbor@okaxis', $order->upi_vpa_snapshot);
        $this->assertSame($restaurant->name, $order->upi_payee_name_snapshot);
        $this->assertSame(45000, $order->grand_total_minor);
        $this->assertSame(20, $order->payment_validity_minutes_snapshot);
        $this->assertNull($order->payment_due_at);

        $restaurant->forceFill(['upi_vpa' => 'changed@okaxis', 'name' => 'Changed Restaurant'])->save();
        $this->get('/o/'.$requestToken)->assertOk()
            ->assertSee('Order sent to kitchen')
            ->assertSee($order->display_number)
            ->assertDontSee($order->order_number)
            ->assertSee('Your order is in the kitchen queue')
            ->assertDontSee(route('guest-orders.payment-qr', $requestToken), false)
            ->assertDontSee('changed@okaxis');

        $order->forceFill(['status' => 'served'])->save();
        $this->markAllLineItemsServed($order);
        $this->post(route('guest-orders.request-bill', $requestToken))->assertRedirect('/o/'.$requestToken);
        $this->post(route('guest-orders.payment-method', $requestToken), ['payment_method' => 'upi'])->assertRedirect('/o/'.$requestToken);
        $order->refresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('upi', $order->payment_method);
        $this->assertTrue($order->payment_due_at->between(now()->addMinutes(19), now()->addMinutes(21)));

        $this->get('/o/'.$requestToken)->assertOk()
            ->assertSee('Your bill is ready')
            ->assertSee('Total ₹450.00')
            ->assertSee('harbor@okaxis')
            ->assertSee('Download payment QR (SVG)')
            ->assertSee(route('guest-orders.payment-qr', $requestToken), false);

        $qr = $this->get(route('guest-orders.payment-qr', $requestToken))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('<svg', $qr->getContent());

        $this->get(route('guest-orders.payment-qr', $requestToken).'?download=1')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="tableleaf-order-'.$order->display_number.'-upi.svg"');
    }

    public function test_qr_is_hidden_after_expiry_and_order_can_still_be_confirmed_by_staff(): void
    {
        [$restaurant, $menu, $table, $dish, $owner] = $this->restaurantWithOrdering(withOwner: true);
        $restaurant->forceFill(['upi_vpa' => 'harbor@okaxis', 'upi_payment_validity_minutes' => 1])->save();
        $requestToken = Str::random(64);
        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);
        $order = RestaurantOrder::query()->sole();
        $this->post(route('guest-orders.request-bill', $requestToken))->assertStatus(409);
        $this->markAllLineItemsServed($order);
        $this->post(route('guest-orders.request-bill', $requestToken))->assertRedirect('/o/'.$requestToken);
        $this->post(route('guest-orders.payment-method', $requestToken), ['payment_method' => 'upi'])->assertRedirect('/o/'.$requestToken);
        $order->refresh();
        $order->forceFill(['payment_due_at' => now()->subSecond()])->save();

        $this->get('/o/'.$requestToken)->assertOk()
            ->assertSee('payment window ended')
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
            'payment_method' => 'upi',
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

    public function test_unpaid_order_is_visible_to_kitchen_and_can_be_advanced_before_payment(): void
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
            ->assertSee('Grilled fish')
            ->assertSee('Move 1 to Preparing');
        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), [
            'status' => 'preparing',
        ])->assertRedirect(route('restaurant-orders.kitchen', $restaurant->slug));
        $this->assertSame('preparing', $line->fresh()->status);
    }

    public function test_zero_total_order_can_request_its_bill_without_starting_a_zero_amount_upi_payment(): void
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
        $this->markAllLineItemsServed($order);
        $this->get('/o/'.$requestToken)->assertOk()->assertSee('Request bill');
        $this->post(route('guest-orders.request-bill', $requestToken))->assertRedirect('/o/'.$requestToken);
        $this->assertSame('not_required', $order->fresh()->payment_status);
        $this->get('/o/'.$requestToken)->assertOk()
            ->assertSee('No payment is due for this order.')
            ->assertDontSee('payment-qr.svg', false);
        $this->post(route('guest-orders.payment-method', $requestToken), ['payment_method' => 'upi'])->assertStatus(409);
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
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertNull($order->upi_vpa_snapshot);
        $this->assertNull($order->payment_due_at);
        $this->get('/o/'.$requestToken)->assertOk()->assertSee('Order sent to kitchen');
    }

    public function test_customer_can_request_bill_choose_upi_and_upload_private_evidence_for_waiter_review(): void
    {
        Storage::fake('local');
        [$restaurant, $menu, $table, $dish, $owner] = $this->restaurantWithOrdering('bill-upi', withOwner: true, kitchenEnabled: true);
        $restaurant->forceFill(['upi_vpa' => 'harbor@okaxis'])->save();
        $waiter = User::factory()->create();
        $restaurant->users()->attach($waiter, ['role' => RestaurantRole::Waiter->value]);
        $requestToken = Str::random(64);

        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);
        $order = RestaurantOrder::query()->with('lines')->sole();
        $line = $order->lines->sole();

        $this->actingAs($owner, 'web')->get(route('restaurant-orders.kitchen', $restaurant->slug))
            ->assertOk()->assertSee('Grilled fish')->assertSee('Move 1 to Preparing');
        foreach (['preparing', 'ready', 'served'] as $status) {
            $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => $status])
                ->assertRedirect(route('restaurant-orders.kitchen', $restaurant->slug));
        }

        $this->get('/o/'.$requestToken)->assertOk()
            ->assertSee('Request bill')
            ->assertDontSee(route('guest-orders.payment-qr', $requestToken), false);
        $this->post(route('guest-orders.request-bill', $requestToken))->assertRedirect('/o/'.$requestToken);
        $firstBillRequest = $order->fresh()->bill_requested_at;
        $this->post(route('guest-orders.request-bill', $requestToken))->assertRedirect('/o/'.$requestToken);
        $this->assertTrue($order->fresh()->bill_requested_at->equalTo($firstBillRequest));
        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->get('/o/'.$requestToken)->assertOk()->assertSee('Pay online with UPI')->assertDontSee('payment-qr.svg', false);

        $this->post(route('guest-orders.payment-method', $requestToken), ['payment_method' => 'upi'])->assertRedirect('/o/'.$requestToken);
        $this->get('/o/'.$requestToken)->assertOk()->assertSee('Total ₹450.00');
        $this->from('/o/'.$requestToken)->post(route('guest-orders.payment-evidence', $requestToken), [
            'payment_evidence' => UploadedFile::fake()->createWithContent('payment.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
        ])->assertSessionHasErrors('payment_evidence');
        $this->post(route('guest-orders.payment-evidence', $requestToken), [
            'payment_evidence' => UploadedFile::fake()->image('upi-proof.png', 900, 1200),
            'payment_status' => 'paid',
        ])->assertRedirect('/o/'.$requestToken);

        $order = $order->fresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertNotNull($order->payment_evidence_path);
        $this->assertTrue(Storage::disk('local')->exists($order->payment_evidence_path));
        $this->get(route('guest-orders.status', $requestToken))->assertOk()
            ->assertJsonPath('data.order.payment_status', 'pending')
            ->assertJsonMissingPath('data.order.payment_evidence_path');

        $this->actingAs($waiter, 'web')->get(route('restaurant-orders.payments', $restaurant->slug))
            ->assertOk()->assertSee('Review customer screenshot')->assertSee('not automatically verified');
        $evidence = $this->get(route('restaurant-orders.payments.evidence', [$restaurant->slug, $order->id]))
            ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=order-'.$order->id.'-payment-evidence.png');
        $this->assertSame('image/png', Storage::disk('local')->mimeType($order->payment_evidence_path));
        $this->post(route('restaurant-orders.payments.update', [$restaurant->slug, $order->id]), [
            'payment_status' => 'paid',
            'payment_method' => 'upi',
            'payment_reference' => 'UPI991122',
        ])->assertRedirect(route('restaurant-orders.payments', $restaurant->slug));
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame($waiter->id, $order->fresh()->payment_confirmed_by_user_id);
    }

    public function test_waiter_can_mark_direct_payment_paid_but_kitchen_cannot_manage_payments(): void
    {
        [$restaurant, $menu, $table, $dish] = $this->restaurantWithOrdering('waiter-payment', withOwner: true, kitchenEnabled: true);
        $waiter = User::factory()->create();
        $kitchen = User::factory()->create();
        $restaurant->users()->attach($waiter, ['role' => RestaurantRole::Waiter->value]);
        $restaurant->users()->attach($kitchen, ['role' => RestaurantRole::Kitchen->value]);
        $requestToken = Str::random(64);
        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);
        $order = RestaurantOrder::query()->sole();
        $this->markAllLineItemsServed($order);
        $this->post(route('guest-orders.request-bill', $requestToken))->assertRedirect('/o/'.$requestToken);
        $this->get('/o/'.$requestToken)->assertOk()->assertSee('Pay the waiter at your table');

        $this->actingAs($kitchen, 'web')->get(route('restaurant-orders.payments', $restaurant->slug))->assertForbidden();
        $this->post(route('restaurant-orders.payments.update', [$restaurant->slug, $order->id]), [
            'payment_status' => 'paid', 'payment_method' => 'cash',
        ])->assertForbidden();
        $this->actingAs($waiter, 'web')->post(route('restaurant-orders.payments.update', [$restaurant->slug, $order->id]), [
            'payment_status' => 'paid', 'payment_method' => 'cash',
        ])->assertRedirect(route('restaurant-orders.payments', $restaurant->slug));

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('cash', $order->fresh()->payment_method);
        $this->assertSame($waiter->id, $order->fresh()->payment_confirmed_by_user_id);
    }

    public function test_switching_from_upi_to_waiter_payment_clears_stale_payment_evidence(): void
    {
        Storage::fake('local');
        [$restaurant, $menu, $table, $dish] = $this->restaurantWithOrdering('switch-payment');
        $restaurant->forceFill(['upi_vpa' => 'harbor@okaxis'])->save();
        $requestToken = Str::random(64);
        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);

        $order = RestaurantOrder::query()->with('lines')->sole();
        $this->markAllLineItemsServed($order);
        $this->post(route('guest-orders.request-bill', $requestToken))->assertRedirect('/o/'.$requestToken);
        $this->post(route('guest-orders.payment-method', $requestToken), ['payment_method' => 'upi'])->assertRedirect('/o/'.$requestToken);
        $this->post(route('guest-orders.payment-evidence', $requestToken), [
            'payment_evidence' => UploadedFile::fake()->image('upi-proof.png'),
        ])->assertRedirect('/o/'.$requestToken);

        $order->refresh();
        $evidencePath = $order->payment_evidence_path;
        $this->assertNotNull($evidencePath);
        $this->assertTrue(Storage::disk('local')->exists($evidencePath));

        $this->post(route('guest-orders.payment-method', $requestToken), ['payment_method' => 'at_restaurant'])
            ->assertRedirect('/o/'.$requestToken);

        $this->assertNull($order->fresh()->payment_evidence_path);
        $this->assertFalse(Storage::disk('local')->exists($evidencePath));
    }

    public function test_customer_can_add_items_to_the_same_order_until_bill_is_requested(): void
    {
        [$restaurant, $menu, $table, $dish, $owner] = $this->restaurantWithOrdering('add-order-items', withOwner: true, kitchenEnabled: true);
        $requestToken = Str::random(64);
        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);

        $order = RestaurantOrder::query()->with('lines')->sole();
        $firstLine = $order->lines->sole();
        $originalDisplayNumber = $order->display_number;
        foreach (['preparing', 'ready', 'served'] as $status) {
            $this->actingAs($owner, 'web')->post(route('restaurant-orders.lines.status', [
                $restaurant->slug,
                $order->id,
                $firstLine->id,
            ]), ['status' => $status])->assertRedirect(route('restaurant-orders.kitchen', $restaurant->slug));
        }

        $this->get('/o/'.$requestToken)->assertOk()
            ->assertSee('Add more items')
            ->assertSee($originalDisplayNumber)
            ->assertDontSee($order->order_number);

        $addition = [
            'menu_id' => $menu->id,
            'table_key' => $table->public_key,
            'submission_token' => Str::random(64),
            'items' => [[
                'public_id' => $dish->public_id,
                'quantity' => 2,
            ]],
        ];
        $this->post(route('guest-orders.append-items', $requestToken), $addition)
            ->assertRedirect('/o/'.$requestToken);

        $order->refresh();
        $lines = $order->lines()->orderBy('id')->get();
        $this->assertCount(1, $lines, 'The same dish serving must stay on one kitchen line across rounds.');
        $this->assertSame('submitted', $lines[0]->status);
        $this->assertSame(3, $lines[0]->quantity);
        $this->assertSame(2, $lines[0]->submitted_quantity);
        $this->assertSame(1, $lines[0]->served_quantity);
        $this->assertSame('submitted', $lines[0]->status);
        $this->assertSame('submitted', $order->status);
        $this->assertSame(135000, $order->subtotal_minor);
        $this->assertSame($originalDisplayNumber, $order->display_number);
        $this->assertSame('unpaid', $order->payment_status);

        $this->post(route('guest-orders.append-items', $requestToken), $addition)
            ->assertRedirect('/o/'.$requestToken);
        $this->assertSame(1, $order->lines()->count(), 'A retry with the same submission token must not duplicate items.');
        $this->post(route('guest-orders.request-bill', $requestToken))->assertStatus(409);
        $this->get(route('guest-orders.status', $requestToken))->assertOk()
            ->assertJsonCount(1, 'data.lines')
            ->assertJsonPath('data.lines.0.quantity', 3)
            ->assertJsonPath('data.lines.0.submitted_quantity', 2)
            ->assertJsonPath('data.lines.0.served_quantity', 1)
            ->assertJsonPath('data.order.number', $originalDisplayNumber);
        $this->actingAs($owner, 'web')->get(route('restaurant-orders.kitchen', $restaurant->slug))
            ->assertOk()->assertSee($originalDisplayNumber)->assertSee('Grilled fish');

        foreach (['preparing', 'ready', 'served'] as $status) {
            $this->actingAs($owner, 'web')->post(route('restaurant-orders.lines.status', [
                $restaurant->slug,
                $order->id,
                $lines[0]->id,
            ]), ['status' => $status])->assertRedirect(route('restaurant-orders.kitchen', $restaurant->slug));
        }
        $this->post(route('guest-orders.request-bill', $requestToken))->assertRedirect('/o/'.$requestToken);
        $this->get('/o/'.$requestToken)->assertOk()->assertDontSee('Add more items');
        $this->post(route('guest-orders.append-items', $requestToken), [
            ...$addition,
            'submission_token' => Str::random(64),
        ])->assertStatus(409);
    }

    public function test_duplicate_identical_selections_in_one_submission_are_grouped_into_one_priced_line(): void
    {
        [$restaurant, $menu, $table, $dish] = $this->restaurantWithOrdering('duplicate-variant-lines');
        $small = MenuItemVariant::factory()->forItem($dish)->create(['name' => 'Qtr', 'price_minor' => 12500]);
        $large = MenuItemVariant::factory()->forItem($dish)->create(['name' => 'Full', 'price_minor' => 32000]);
        $requestToken = Str::random(64);

        $this->post(route('guest-orders.store', $restaurant->slug), [
            'menu_id' => $menu->id,
            'table_key' => $table->public_key,
            'request_token' => $requestToken,
            'items' => [
                ['public_id' => $dish->public_id, 'quantity' => 1, 'variant_id' => $small->id],
                ['public_id' => $dish->public_id, 'quantity' => 1, 'variant_id' => $small->id],
                ['public_id' => $dish->public_id, 'quantity' => 2, 'variant_id' => $large->id],
            ],
        ])->assertRedirect('/o/'.$requestToken)->assertSessionHasNoErrors();

        $order = RestaurantOrder::query()->with('lines')->sole();
        $this->assertCount(2, $order->lines);
        $this->assertSame(['Qtr', 'Full'], $order->lines->pluck('variant_name')->all());
        $this->assertSame([2, 2], $order->lines->pluck('quantity')->all());
        $this->assertSame([12500, 32000], $order->lines->pluck('unit_price_minor')->all());
        $this->assertSame(89000, $order->subtotal_minor);
    }

    public function test_a_serving_reordered_after_its_price_changes_keeps_a_separate_price_snapshot(): void
    {
        [$restaurant, $menu, $table, $dish] = $this->restaurantWithOrdering('variant-price-snapshot');
        $full = MenuItemVariant::factory()->forItem($dish)->create(['name' => 'Full', 'price_minor' => 45000]);
        $requestToken = Str::random(64);
        $this->post(route('guest-orders.store', $restaurant->slug), [
            'menu_id' => $menu->id,
            'table_key' => $table->public_key,
            'request_token' => $requestToken,
            'items' => [['public_id' => $dish->public_id, 'quantity' => 1, 'variant_id' => $full->id]],
        ])->assertRedirect('/o/'.$requestToken);

        $order = RestaurantOrder::query()->with('lines')->sole();
        $full->update(['price_minor' => 48000]);
        $this->post(route('guest-orders.append-items', $requestToken), [
            'menu_id' => $menu->id,
            'table_key' => $table->public_key,
            'submission_token' => Str::random(64),
            'items' => [['public_id' => $dish->public_id, 'quantity' => 1, 'variant_id' => $full->id]],
        ])->assertRedirect('/o/'.$requestToken);

        $lines = $order->lines()->orderBy('id')->get();
        $this->assertCount(2, $lines);
        $this->assertSame([45000, 48000], $lines->pluck('unit_price_minor')->all());
        $this->assertSame([45000, 48000], $lines->pluck('line_total_minor')->all());
        $this->assertSame(93000, $order->fresh()->subtotal_minor);
    }

    public function test_appending_to_a_legacy_duplicate_selection_consolidates_progress_and_history(): void
    {
        [$restaurant, $menu, $table, $dish] = $this->restaurantWithOrdering('legacy-duplicate-lines');
        $requestToken = Str::random(64);
        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);
        $order = RestaurantOrder::query()->with('lines')->sole();
        $canonicalLine = $order->lines->sole();
        $canonicalLine->forceFill([
            'status' => 'ready',
            'submitted_quantity' => 0,
            'ready_quantity' => 1,
        ])->save();
        $duplicateLine = $order->lines()->create([
            'restaurant_id' => $restaurant->id,
            'menu_item_id' => $dish->id,
            'menu_item_variant_id' => null,
            'menu_name' => $canonicalLine->menu_name,
            'category_name' => $canonicalLine->category_name,
            'item_name' => $canonicalLine->item_name,
            'variant_name' => null,
            'quantity' => 1,
            'submitted_quantity' => 1,
            'preparing_quantity' => 0,
            'ready_quantity' => 0,
            'served_quantity' => 0,
            'unit_price_minor' => $canonicalLine->unit_price_minor,
            'line_total_minor' => $canonicalLine->unit_price_minor,
            'status' => 'submitted',
        ]);
        DB::table('restaurant_order_status_events')->insert([
            'restaurant_id' => $restaurant->id,
            'restaurant_order_id' => $order->id,
            'restaurant_order_line_id' => $duplicateLine->id,
            'changed_by' => null,
            'from_status' => 'preparing',
            'to_status' => 'ready',
            'quantity' => 1,
            'changed_at' => now(),
        ]);

        $this->post(route('guest-orders.append-items', $requestToken), [
            'menu_id' => $menu->id,
            'table_key' => $table->public_key,
            'submission_token' => Str::random(64),
            'items' => [['public_id' => $dish->public_id, 'quantity' => 1]],
        ])->assertRedirect('/o/'.$requestToken);

        $lines = $order->lines()->get();
        $this->assertCount(1, $lines);
        $this->assertSame(3, $lines->sole()->quantity);
        $this->assertSame(2, $lines->sole()->submitted_quantity);
        $this->assertSame(1, $lines->sole()->ready_quantity);
        $this->assertSame(135000, $lines->sole()->line_total_minor);
        $this->assertDatabaseHas('restaurant_order_status_events', [
            'restaurant_order_line_id' => $canonicalLine->id,
            'from_status' => 'preparing',
            'to_status' => 'ready',
            'quantity' => 1,
        ]);
        $this->assertDatabaseMissing('restaurant_order_lines', ['id' => $duplicateLine->id]);
        $this->assertSame(135000, $order->fresh()->subtotal_minor);
    }

    public function test_appended_items_recalculate_with_the_order_tax_snapshot(): void
    {
        [$restaurant, $menu, $table, $dish] = $this->restaurantWithOrdering('append-tax-snapshot', receiptsEnabled: true);
        $restaurant->taxes()->create([
            'key' => 'service-tax',
            'label' => 'Service tax',
            'rate_basis_points' => 500,
            'active' => true,
            'position' => 0,
        ]);
        $requestToken = Str::random(64);
        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);
        $order = RestaurantOrder::query()->sole();
        $restaurant->taxes()->where('key', 'service-tax')->update([
            'label' => 'Changed tax',
            'rate_basis_points' => 1000,
        ]);

        $this->post(route('guest-orders.append-items', $requestToken), [
            'menu_id' => $menu->id,
            'table_key' => $table->public_key,
            'submission_token' => Str::random(64),
            'items' => [['public_id' => $dish->public_id, 'quantity' => 1]],
        ])->assertRedirect('/o/'.$requestToken);

        $order->refresh();
        $this->assertSame(90000, $order->subtotal_minor);
        $this->assertSame(90000, $order->grand_total_minor);
        $this->assertSame(4286, $order->tax_total_minor);
        $this->assertDatabaseHas('restaurant_order_taxes', [
            'restaurant_id' => $restaurant->id,
            'restaurant_order_id' => $order->id,
            'key' => 'service-tax',
            'label' => 'Service tax',
            'rate_basis_points' => 500,
            'taxable_minor' => 85714,
            'amount_minor' => 4286,
        ]);
    }

    public function test_customer_can_append_two_variants_of_the_same_dish_while_an_item_is_preparing(): void
    {
        [$restaurant, $menu, $table, $dish, $owner] = $this->restaurantWithOrdering('append-variants', withOwner: true, kitchenEnabled: true);
        $requestToken = Str::random(64);
        $this->post(route('guest-orders.store', $restaurant->slug), $this->orderInput($menu, $table, $dish, $requestToken))
            ->assertRedirect('/o/'.$requestToken);

        $order = RestaurantOrder::query()->with('lines')->sole();
        $firstLine = $order->lines->sole();
        $this->actingAs($owner, 'web')->post(route('restaurant-orders.lines.status', [
            $restaurant->slug,
            $order->id,
            $firstLine->id,
        ]), ['status' => 'preparing'])->assertRedirect(route('restaurant-orders.kitchen', $restaurant->slug));

        $small = MenuItemVariant::factory()->forItem($dish)->create(['name' => 'Small', 'price_minor' => 12000]);
        $large = MenuItemVariant::factory()->forItem($dish)->create(['name' => 'Large', 'price_minor' => 18000]);
        $this->get('/o/'.$requestToken)->assertOk()->assertSee('Add more items');
        $this->post(route('guest-orders.append-items', $requestToken), [
            'menu_id' => $menu->id,
            'table_key' => $table->public_key,
            'submission_token' => Str::random(64),
            'items' => [
                ['public_id' => $dish->public_id, 'quantity' => 1, 'variant_id' => $small->id],
                ['public_id' => $dish->public_id, 'quantity' => 1, 'variant_id' => $large->id],
            ],
        ])->assertRedirect('/o/'.$requestToken);

        $order->refresh();
        $lines = $order->lines()->orderBy('id')->get();
        $this->assertCount(3, $lines);
        $this->assertSame(['preparing', 'submitted', 'submitted'], $lines->pluck('status')->all());
        $this->assertSame(['Small', 'Large'], $lines->slice(1)->pluck('variant_name')->all());
        $this->assertSame(75000, $order->subtotal_minor);
        $this->assertSame('preparing', $order->status);

        $this->get(route('guest-orders.status', $requestToken))->assertOk()
            ->assertJsonCount(3, 'data.lines')
            ->assertJsonPath('data.lines.0.status', 'preparing')
            ->assertJsonPath('data.lines.1.status', 'submitted')
            ->assertJsonPath('data.lines.2.status', 'submitted');
    }

    /** @return array{Restaurant, Menu, RestaurantTable, MenuItem, ?User} */
    private function restaurantWithOrdering(
        string $slug = 'harbor-upi',
        bool $withOwner = false,
        bool $kitchenEnabled = false,
        bool $receiptsEnabled = false,
    ): array {
        $features = [
            'table_management' => true,
            'guest_ordering' => true,
            'kitchen_display' => $kitchenEnabled,
            'customer_order_tracking' => true,
            'order_receipts' => $receiptsEnabled,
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

    private function markAllLineItemsServed(RestaurantOrder $order): void
    {
        $order->lines()->update([
            'status' => 'served',
            'submitted_quantity' => 0,
            'preparing_quantity' => 0,
            'ready_quantity' => 0,
            'served_quantity' => DB::raw('quantity'),
        ]);
        $order->forceFill(['status' => 'served'])->save();
    }
}
