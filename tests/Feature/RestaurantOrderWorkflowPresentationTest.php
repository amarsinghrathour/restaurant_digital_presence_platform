<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantOrderWorkflowPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_kitchen_member_sees_a_responsive_queue_and_only_the_next_line_action(): void
    {
        [$restaurant, $table] = $this->restaurantWithOrderingFeatures();
        $kitchenUser = $this->member($restaurant, RestaurantRole::Kitchen);
        $order = $restaurant->orders()->create([
            'restaurant_table_id' => $table->id,
            'menu_id' => $restaurant->defaultMenu->id,
            'request_token_hash' => hash('sha256', Str::random(64)),
            'status' => 'submitted',
            'restaurant_name' => $restaurant->name,
            'menu_name' => $restaurant->defaultMenu->name,
            'table_name' => $table->name,
            'currency' => 'INR',
            'subtotal_minor' => 2800,
            'total_minor' => 2800,
            'placed_at' => now(),
        ]);
        $line = $order->lines()->create([
            'restaurant_id' => $restaurant->id,
            'menu_name' => $order->menu_name,
            'category_name' => 'Plates',
            'item_name' => 'Grilled fish',
            'variant_name' => 'Large',
            'quantity' => 2,
            'unit_price_minor' => 1400,
            'line_total_minor' => 2800,
            'status' => 'submitted',
        ]);

        $this->actingAs($kitchenUser, 'web')
            ->get(route('restaurant-orders.kitchen', $restaurant->slug))
            ->assertOk()
            ->assertSee('Kitchen orders')
            ->assertSee('Live queue · checking every 5 seconds')
            ->assertSee($table->name)
            ->assertSee('Grilled fish')
            ->assertSee('Large')
            ->assertSee('2×')
            ->assertSee('data-poll-url="'.route('restaurant-orders.kitchen.poll', $restaurant->slug).'"', false)
            ->assertSee('PDF')
            ->assertSee('PNG')
            ->assertSee('SVG')
            ->assertSee(route('restaurant-orders.receipt', [$restaurant->slug, $order->id]), false)
            ->assertSee(route('restaurant-orders.receipt-format', [$restaurant->slug, $order->id, 'png']), false)
            ->assertSee(route('restaurant-orders.receipt-format', [$restaurant->slug, $order->id, 'svg']), false)
            ->assertSee('name="status" value="preparing"', false)
            ->assertSee(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), false)
            ->assertSee('name="quantity"', false)
            ->assertSee('Move 1 to Preparing')
            ->assertDontSee('Cancel order')
            ->assertDontSee('name="status" value="served"', false);

        $line->update(['status' => 'ready', 'submitted_quantity' => 0, 'ready_quantity' => 2]);
        $order->forceFill(['status' => 'ready'])->save();
        $this->get(route('restaurant-orders.kitchen', $restaurant->slug))
            ->assertOk()
            ->assertSee('data-can-serve="0"', false)
            ->assertSee('Waiting for waiter')
            ->assertDontSee('name="status" value="served"', false);

        $waiter = $this->member($restaurant, RestaurantRole::Waiter);
        $this->actingAs($waiter, 'web')->get(route('restaurant-orders.kitchen', $restaurant->slug))
            ->assertOk()->assertSee('data-can-serve="1"', false)
            ->assertSee('name="status" value="served"', false)->assertSee('Move 1 to Served');

        $restaurant->feature_preferences = array_merge($restaurant->feature_preferences, ['order_receipts' => false]);
        $restaurant->save();

        $this->get(route('restaurant-orders.kitchen', $restaurant->slug))
            ->assertOk()
            ->assertDontSee('data-receipt-action', false);
    }

    public function test_guest_confirmation_shows_per_item_live_status_only_when_tracking_is_enabled(): void
    {
        [$restaurant, $table] = $this->restaurantWithOrderingFeatures();
        $requestToken = Str::random(64);
        $order = $restaurant->orders()->create([
            'restaurant_table_id' => $table->id,
            'menu_id' => $restaurant->defaultMenu->id,
            'request_token_hash' => hash('sha256', $requestToken),
            'status' => 'preparing',
            'restaurant_name' => $restaurant->name,
            'menu_name' => $restaurant->defaultMenu->name,
            'table_name' => $table->name,
            'currency' => 'INR',
            'subtotal_minor' => 2800,
            'total_minor' => 2800,
            'placed_at' => now(),
        ]);
        $line = $order->lines()->create([
            'restaurant_id' => $restaurant->id,
            'menu_name' => $order->menu_name,
            'category_name' => 'Plates',
            'item_name' => 'Grilled fish',
            'variant_name' => 'Large',
            'quantity' => 2,
            'unit_price_minor' => 1400,
            'line_total_minor' => 2800,
            'status' => 'ready',
        ]);

        $this->get(route('guest-orders.confirmation', $requestToken))
            ->assertOk()
            ->assertSee('Follow your order')
            ->assertSee('data-status-url="'.route('guest-orders.status', $requestToken).'"', false)
            ->assertSee('data-line-id="'.$line->id.'"', false)
            ->assertSee('data-line-status data-status="ready"', false)
            ->assertSee('aria-current="step"', false)
            ->assertSee('Ready')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $restaurant->feature_preferences = [
            'table_management' => true,
            'guest_ordering' => true,
            'kitchen_display' => true,
            'customer_order_tracking' => false,
            'order_receipts' => false,
        ];
        $restaurant->save();

        $this->get(route('guest-orders.confirmation', $requestToken))
            ->assertOk()
            ->assertDontSee('Follow your order')
            ->assertDontSee('data-guest-order-tracking', false)
            ->assertDontSee('data-receipt-action', false)
            ->assertSee('Order sent to kitchen');
    }

    /** @return array{Restaurant, RestaurantTable} */
    private function restaurantWithOrderingFeatures(): array
    {
        $restaurant = Restaurant::create([
            'name' => 'Harbor',
            'slug' => 'harbor',
            'published_at' => now(),
        ]);
        $snapshot = $restaurant->planSnapshot();
        $snapshot['features'] = array_merge($snapshot['features'], [
            'table_management' => true,
            'guest_ordering' => true,
            'kitchen_display' => true,
            'customer_order_tracking' => true,
            'order_receipts' => true,
        ]);
        $restaurant->forceFill([
            'restaurant_plan_snapshot' => $snapshot,
            'feature_preferences' => [
                'table_management' => true,
                'guest_ordering' => true,
                'kitchen_display' => true,
                'customer_order_tracking' => true,
                'order_receipts' => true,
            ],
        ])->save();
        $table = $restaurant->tables()->create(['name' => 'Patio 4']);

        return [$restaurant->fresh(), $table];
    }

    private function member(Restaurant $restaurant, RestaurantRole $role): User
    {
        $user = User::factory()->create();
        $restaurant->users()->attach($user, ['role' => $role->value]);

        return $user;
    }
}
