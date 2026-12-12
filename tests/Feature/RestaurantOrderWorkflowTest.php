<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\RestaurantDomain;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderLine;
use App\Models\RestaurantPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantOrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_line_statuses_move_forward_atomically_with_actor_audit_and_immutable_snapshots(): void
    {
        [$restaurant, $order, $line, $owner] = $this->orderedRestaurant();
        $this->actingAs($owner);

        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => 'ready'])
            ->assertUnprocessable();
        $this->assertSame('submitted', $line->fresh()->status);

        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => 'preparing'])
            ->assertRedirect(route('restaurant-orders.kitchen', $restaurant->slug));
        $this->assertSame('preparing', $line->fresh()->status);
        $this->assertSame('preparing', $order->fresh()->status);
        $this->assertSame(1900, $line->fresh()->unit_price_minor);
        $this->assertSame(3800, $line->fresh()->line_total_minor);
        $this->assertDatabaseHas('restaurant_order_status_events', [
            'restaurant_id' => $restaurant->id,
            'restaurant_order_id' => $order->id,
            'restaurant_order_line_id' => $line->id,
            'changed_by' => $owner->id,
            'from_status' => 'submitted',
            'to_status' => 'preparing',
        ]);

        foreach (['ready', 'served'] as $status) {
            $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => $status])
                ->assertRedirect();
        }
        $this->assertSame('served', $order->fresh()->status);
        $this->assertSame(3, \DB::table('restaurant_order_status_events')->where('restaurant_order_id', $order->id)->count());
    }

    public function test_kitchen_role_prepares_orders_but_waiter_marks_items_served(): void
    {
        [$restaurant, $order, $line] = $this->orderedRestaurant();
        $kitchen = User::factory()->create();
        $restaurant->users()->attach($kitchen, ['role' => RestaurantRole::Kitchen->value]);
        $this->actingAs($kitchen);

        $this->get(route('restaurant-orders.kitchen', $restaurant->slug))->assertOk();
        $this->get(route('restaurant-orders.kitchen.poll', $restaurant->slug))->assertOk();
        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => 'preparing'])
            ->assertRedirect();
        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => 'ready'])
            ->assertRedirect();
        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => 'served'])
            ->assertForbidden();
        $waiter = User::factory()->create();
        $restaurant->users()->attach($waiter, ['role' => RestaurantRole::Waiter->value]);
        $this->actingAs($waiter)->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => 'served'])
            ->assertRedirect();
        $this->assertSame('served', $order->fresh()->status);
        $this->assertFalse(RestaurantRole::Kitchen->canEditMenu());
        $this->assertFalse(RestaurantRole::Kitchen->canEditPrices());
        $this->assertFalse(RestaurantRole::Kitchen->canManageStaff());
        $this->assertFalse(RestaurantRole::Kitchen->canEditAppearance());
        $this->assertFalse(RestaurantRole::Kitchen->canServeOrderItems());
        $this->assertTrue(RestaurantRole::Waiter->canServeOrderItems());
    }

    public function test_only_owner_manager_kitchen_and_waiter_roles_can_read_or_update_the_queue(): void
    {
        [$restaurant, $order, $line] = $this->orderedRestaurant();
        foreach ([RestaurantRole::MenuEditor, RestaurantRole::PricingManager, RestaurantRole::Viewer] as $role) {
            $staff = User::factory()->create();
            $restaurant->users()->attach($staff, ['role' => $role->value]);

            $this->actingAs($staff)->get(route('restaurant-orders.kitchen', $restaurant->slug))->assertForbidden();
            $this->get(route('restaurant-orders.kitchen.poll', $restaurant->slug))->assertForbidden();
            $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => 'preparing'])
                ->assertForbidden();
        }

        $manager = User::factory()->create();
        $restaurant->users()->attach($manager, ['role' => RestaurantRole::Manager->value]);
        $this->actingAs($manager)->get(route('restaurant-orders.kitchen', $restaurant->slug))->assertOk();
        $this->get(route('restaurant-orders.kitchen.poll', $restaurant->slug))->assertOk();
        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => 'preparing'])
            ->assertRedirect();
        $this->assertSame('preparing', $line->fresh()->status);

        $unaffiliated = User::factory()->create();
        $this->actingAs($unaffiliated)->get(route('restaurant-orders.kitchen', $restaurant->slug))->assertNotFound();
        $this->get(route('restaurant-orders.kitchen.poll', $restaurant->slug))->assertNotFound();
        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => 'ready'])
            ->assertNotFound();
    }

    public function test_multi_line_aggregate_does_not_regress_when_a_served_line_has_unfinished_siblings(): void
    {
        [$restaurant, $order, $firstLine, $owner] = $this->orderedRestaurant();
        $secondLine = RestaurantOrderLine::query()->create([
            'restaurant_id' => $restaurant->id,
            'restaurant_order_id' => $order->id,
            'menu_name' => $firstLine->menu_name,
            'category_name' => 'Mains',
            'item_name' => 'Mango Lassi',
            'quantity' => 1,
            'unit_price_minor' => 500,
            'line_total_minor' => 500,
        ]);
        $this->actingAs($owner);

        foreach ([[$firstLine, 'preparing', 'preparing'], [$firstLine, 'ready', 'preparing'], [$firstLine, 'served', 'preparing'], [$secondLine, 'preparing', 'preparing'], [$secondLine, 'ready', 'ready'], [$secondLine, 'served', 'served']] as [$line, $next, $aggregate]) {
            $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => $next])
                ->assertRedirect();
            $this->assertSame($aggregate, $order->fresh()->status);
        }
    }

    public function test_partial_quantity_progress_is_visible_and_the_bill_waits_for_every_serving(): void
    {
        [$restaurant, $order, $line, $owner, $token] = $this->orderedRestaurant();
        $this->actingAs($owner);

        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), [
            'status' => 'preparing',
            'quantity' => 1,
        ])->assertRedirect();
        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), [
            'status' => 'ready',
            'quantity' => 1,
        ])->assertRedirect();

        $line->refresh();
        $this->assertSame(2, $line->quantity);
        $this->assertSame(1, $line->submitted_quantity);
        $this->assertSame(0, $line->preparing_quantity);
        $this->assertSame(1, $line->ready_quantity);
        $this->assertSame(0, $line->served_quantity);
        $this->assertSame('submitted', $line->status);
        $this->assertSame('preparing', $order->fresh()->status);
        $this->get('/o/'.$token)->assertOk()->assertSeeText('1/2 ready');
        $this->get(route('restaurant-orders.kitchen', $restaurant->slug))->assertOk()
            ->assertSee('name="quantity"', false)->assertSee('Move 1 to Served');
        $this->get('/o/'.$token.'/status')->assertOk()
            ->assertJsonPath('data.lines.0.quantity', 2)
            ->assertJsonPath('data.lines.0.submitted_quantity', 1)
            ->assertJsonPath('data.lines.0.ready_quantity', 1);
        $this->post('/o/'.$token.'/bill')->assertStatus(409);

        foreach (['served', 'preparing', 'ready', 'served'] as $status) {
            $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), [
                'status' => $status,
                'quantity' => 1,
            ])->assertRedirect();
        }

        $line->refresh();
        $this->assertSame(2, $line->served_quantity);
        $this->assertSame('served', $order->fresh()->status);
        $this->assertDatabaseHas('restaurant_order_status_events', [
            'restaurant_order_line_id' => $line->id,
            'from_status' => 'ready',
            'to_status' => 'served',
            'quantity' => 1,
        ]);
        $this->post('/o/'.$token.'/bill')->assertRedirect('/o/'.$token);
    }

    public function test_kitchen_queue_is_tenant_scoped_and_requires_an_operational_role_and_entitlement(): void
    {
        [$restaurant, $order, $line, $owner] = $this->orderedRestaurant();
        [$otherRestaurant, $otherOrder, $otherLine] = $this->orderedRestaurant('other-kitchen');
        $viewer = User::factory()->create();
        $restaurant->users()->attach($viewer, ['role' => RestaurantRole::Viewer->value]);
        $this->actingAs($viewer)->get(route('restaurant-orders.kitchen', $restaurant->slug))->assertForbidden();

        $this->actingAs($owner)->get(route('restaurant-orders.kitchen.poll', $restaurant->slug))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.order.id', $order->id)
            ->assertJsonMissing(['number' => $otherOrder->order_number]);
        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $otherOrder->id, $otherLine->id]), ['status' => 'preparing'])
            ->assertNotFound();

        $restaurant->feature_preferences = ['table_management' => true, 'guest_ordering' => true, 'kitchen_display' => false];
        $restaurant->save();
        $this->get(route('restaurant-orders.kitchen.poll', $restaurant->slug))->assertNotFound();
        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => 'preparing'])
            ->assertNotFound();
    }

    public function test_guest_tracking_is_token_scoped_read_only_and_disabled_with_plan_preference(): void
    {
        [$restaurant, $order, $line, , $token] = $this->orderedRestaurant();
        $this->get('/o/'.$token.'/status')->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.order.number', $order->display_number)
            ->assertJsonPath('data.lines.0.name', $line->item_name)
            ->assertJsonPath('data.lines.0.status', 'submitted')
            ->assertJsonMissingPath('data.lines.0.unit_price_minor');
        $this->post('/o/'.$token.'/status', ['status' => 'served'])->assertMethodNotAllowed();

        $restaurant->feature_preferences = ['table_management' => true, 'guest_ordering' => true, 'customer_order_tracking' => false];
        $restaurant->save();
        $this->get('/o/'.$token.'/status')->assertNotFound();
    }

    public function test_guest_and_kitchen_status_endpoints_stop_when_the_assigned_plan_expires(): void
    {
        [$restaurant, $order, $line, $owner, $token] = $this->orderedRestaurant();
        $restaurant->forceFill(['plan_expires_at' => now()->subSecond()])->save();
        $this->actingAs($owner)
            ->get(route('restaurant-orders.kitchen', $restaurant->slug))->assertNotFound();
        $this->get(route('restaurant-orders.kitchen.poll', $restaurant->slug))->assertNotFound();
        $this->post(route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]), ['status' => 'preparing'])
            ->assertNotFound();
        $this->get('/o/'.$token.'/status')->assertNotFound();
    }

    public function test_custom_domain_guest_polling_is_bound_to_that_domain_tenant(): void
    {
        [$restaurant, $order, , , $token] = $this->orderedRestaurant();
        [, , , , $foreignToken] = $this->orderedRestaurant('foreign-kitchen');
        RestaurantDomain::factory()->for($restaurant)->create([
            'domain' => 'kitchen-orders.example', 'verified_at' => now(), 'tls_verified_at' => now(),
        ]);
        $this->withServerVariables(['HTTPS' => 'on', 'SERVER_PORT' => '443']);

        $this->get('https://kitchen-orders.example/order/'.$token.'/status')->assertOk()
            ->assertJsonPath('data.order.id', $order->id);
        $this->get('https://kitchen-orders.example/order/'.$foreignToken.'/status')->assertNotFound();
    }

    /** @return array{Restaurant, RestaurantOrder, RestaurantOrderLine, User, string} */
    private function orderedRestaurant(string $slug = 'order-kitchen'): array
    {
        $plan = RestaurantPlan::factory()->create(['features' => [
            'table_management' => true,
            'guest_ordering' => true,
            'kitchen_display' => true,
            'customer_order_tracking' => true,
        ]]);
        $restaurant = Restaurant::create(['name' => ucfirst($slug), 'slug' => $slug, 'published_at' => now()]);
        $restaurant->plan()->associate($plan);
        $restaurant->restaurant_plan_snapshot = $plan->assignmentSnapshot();
        $restaurant->feature_preferences = [
            'table_management' => true,
            'guest_ordering' => true,
            'kitchen_display' => true,
            'customer_order_tracking' => true,
        ];
        $restaurant->save();
        $menu = $restaurant->defaultMenu;
        $table = $restaurant->tables()->create(['name' => 'Patio 4']);
        $category = $menu->categories()->create(['name' => 'Mains']);
        $dish = $restaurant->items()->create([
            'name' => 'Paneer Tikka', 'menu_category_id' => $category->id,
            'price_minor' => 1900, 'available' => true,
        ]);
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);
        $token = Str::random(64);
        $this->post(route('guest-orders.store', $restaurant->slug), [
            'menu_id' => $menu->id,
            'table_key' => $table->public_key,
            'request_token' => $token,
            'items' => [['public_id' => $dish->public_id, 'quantity' => 2]],
        ])->assertRedirect('/o/'.$token);
        $order = RestaurantOrder::query()->where('restaurant_id', $restaurant->id)->with('lines')->sole();

        return [$restaurant->fresh(), $order, $order->lines->sole(), $owner, $token];
    }
}
