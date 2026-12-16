<?php

namespace Tests\Feature;

use App\Domain\Plans\EnforceRestaurantPlanLimit;
use App\Domain\Plans\RestaurantPlanUsage;
use App\Domain\Restaurants\ManageRestaurantStaff;
use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RestaurantPlanLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_restaurants_are_assigned_to_the_starter_plan(): void
    {
        $restaurant = $this->restaurant();

        $this->assertSame('starter', $restaurant->plan->slug);
        $this->assertSame(1, $restaurant->menus()->count());
    }

    public function test_plan_limit_enforcement_fails_closed_when_assignment_snapshot_is_missing(): void
    {
        $restaurant = $this->restaurant();
        $restaurant->forceFill(['restaurant_plan_snapshot' => null])->save();

        $this->expectException(\LogicException::class);
        app(EnforceRestaurantPlanLimit::class)
            ->ensureAvailable($restaurant->fresh(), 'menus');
    }

    public function test_legacy_plan_snapshots_receive_no_new_feature_grants(): void
    {
        $restaurant = $this->restaurant();
        $legacySnapshot = $restaurant->restaurant_plan_snapshot;
        unset($legacySnapshot['features']);
        $restaurant->forceFill(['restaurant_plan_snapshot' => $legacySnapshot])->save();

        $this->assertSame([
            'table_management' => false,
            'guest_ordering' => false,
            'kitchen_display' => false,
            'customer_order_tracking' => false,
            'order_receipts' => false,
            'whatsapp_automation' => false,
        ], $restaurant->fresh()->planSnapshot()['features']);
    }

    public function test_plan_limit_blocks_new_menus_but_preserves_existing_rows_after_downgrade(): void
    {
        [$restaurant, $owner] = $this->restaurantWithOwner();
        $existingMenu = $restaurant->defaultMenu;
        $plan = RestaurantPlan::factory()->create(['max_menus' => 1]);
        $this->assignPlan($restaurant, $plan);

        $this->actingAs($owner, 'web')->post(route('workspace.catalog.save', $restaurant->slug), [
            'name' => 'Brunch', 'slug' => 'brunch', 'position' => 1, 'enabled' => 1,
        ])->assertSessionHasErrors('plan_limit');

        $this->assertDatabaseCount('menus', 1);
        $this->assertDatabaseHas('menus', ['id' => $existingMenu->id, 'restaurant_id' => $restaurant->id]);
    }

    public function test_expired_plan_blocks_new_plan_limited_resources_until_the_plan_is_renewed(): void
    {
        [$restaurant, $owner] = $this->restaurantWithOwner();
        $restaurant->forceFill(['plan_expires_at' => now()->subSecond()])->save();

        $this->actingAs($owner, 'web')->post(route('workspace.catalog.save', $restaurant->slug), [
            'name' => 'Brunch', 'slug' => 'brunch', 'position' => 1, 'enabled' => 1,
        ])->assertSessionHasErrors('plan_expired');

        $this->assertDatabaseCount('menus', 1);
        $this->assertSame('starter', $restaurant->fresh()->planSnapshot()['slug']);
    }

    public function test_plan_catalog_edits_do_not_change_existing_assignment_limits(): void
    {
        [$restaurant, $owner] = $this->restaurantWithOwner();
        $plan = RestaurantPlan::factory()->create([
            'name' => 'Original plan',
            'max_menus' => 2,
        ]);
        $this->assignPlan($restaurant, $plan);

        $plan->update(['name' => 'Edited plan', 'max_menus' => 1]);

        $this->assertSame('Original plan', $restaurant->fresh()->planSnapshot()['name']);
        $this->assertSame(2, $restaurant->fresh()->planSnapshot()['max_menus']);

        $this->actingAs($owner, 'web')->post(route('workspace.catalog.save', $restaurant->slug), [
            'name' => 'Brunch', 'slug' => 'brunch', 'position' => 1, 'enabled' => 1,
        ])->assertSessionHasNoErrors();

        $this->post(route('workspace.catalog.save', $restaurant->slug), [
            'name' => 'Dinner', 'slug' => 'dinner', 'position' => 2, 'enabled' => 1,
        ])->assertSessionHasErrors('plan_limit');

        $this->assertDatabaseCount('menus', 2);
    }

    public function test_retiring_a_plan_blocks_new_assignments_but_keeps_current_tenant_capacity(): void
    {
        [$restaurant, $owner] = $this->restaurantWithOwner();
        $plan = RestaurantPlan::factory()->create(['active' => false, 'max_menus' => 2]);
        $this->assignPlan($restaurant, $plan);

        $this->actingAs($owner, 'web')->post(route('workspace.catalog.save', $restaurant->slug), [
            'name' => 'Brunch', 'slug' => 'brunch', 'position' => 1, 'enabled' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('menus', 2);
        $this->assertSame($plan->id, $restaurant->fresh()->restaurant_plan_id);
    }

    public function test_plan_limit_blocks_dish_creation_through_the_restaurant_workspace(): void
    {
        [$restaurant, $owner] = $this->restaurantWithOwner();
        $category = $restaurant->defaultMenu->categories()->create(['name' => 'Main']);
        $restaurant->items()->create([
            'menu_category_id' => $category->id,
            'name' => 'Existing dish',
            'price_minor' => 1200,
        ]);
        $this->assignPlan($restaurant, RestaurantPlan::factory()->create(['max_dishes' => 1]));

        $this->actingAs($owner, 'web')->post(route('workspace.item', $restaurant->slug), [
            'menu_category_id' => $category->id,
            'name' => 'New dish',
            'price' => '15.00',
            'available' => 1,
        ])->assertSessionHasErrors('plan_limit');

        $this->assertDatabaseCount('menu_items', 1);
        $this->assertDatabaseHas('menu_items', ['restaurant_id' => $restaurant->id, 'name' => 'Existing dish']);
    }

    public function test_plan_limit_counts_pending_staff_invitations_before_creating_another(): void
    {
        [$restaurant, $owner] = $this->restaurantWithOwner();
        $plan = RestaurantPlan::factory()->create(['max_staff' => 1]);
        $this->assignPlan($restaurant, $plan);
        $staff = app(ManageRestaurantStaff::class);
        $staff->invite($restaurant, $owner, 'first@example.org', RestaurantRole::MenuEditor);

        try {
            $staff->invite($restaurant, $owner, 'second@example.org', RestaurantRole::Viewer);
            $this->fail('The staff member limit should include pending invitations.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan_limit', $exception->errors());
        }

        $this->assertDatabaseCount('restaurant_invitations', 1);
        $this->assertSame(1, app(RestaurantPlanUsage::class)->forRestaurant($restaurant)['staff']);
    }

    public function test_plan_limit_blocks_creating_active_qr_codes_and_can_be_unlimited(): void
    {
        [$restaurant, $owner] = $this->restaurantWithOwner();
        $this->assignPlan($restaurant, RestaurantPlan::factory()->create(['max_qr_codes' => 1]));
        $payload = [
            'name' => 'Entrance', 'destination' => 'default_menu',
            'foreground' => '#000000', 'background' => '#ffffff',
        ];
        $this->actingAs($owner, 'web');
        $store = route('workspace.qr-codes.store', $restaurant->slug);
        $this->post($store, $payload)->assertSessionHasNoErrors();
        $this->post($store, array_merge($payload, ['name' => 'Patio']))->assertSessionHasErrors('plan_limit');
        $this->assertDatabaseCount('restaurant_qr_codes', 1);

        $unlimited = RestaurantPlan::factory()->create([
            'max_menus' => null, 'max_dishes' => null, 'max_staff' => null,
            'max_qr_codes' => null, 'max_custom_domains' => null,
        ]);
        $this->assignPlan($restaurant, $unlimited);
        $this->post($store, array_merge($payload, ['name' => 'Patio']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('restaurant_qr_codes', 2);
    }

    private function restaurant(string $slug = 'plan-test'): Restaurant
    {
        return Restaurant::create(['name' => 'Plan test', 'slug' => $slug]);
    }

    private function assignPlan(Restaurant $restaurant, RestaurantPlan $plan): void
    {
        $restaurant->forceFill(['restaurant_plan_id' => $plan->id])->save();
    }

    /** @return array{Restaurant, User} */
    private function restaurantWithOwner(): array
    {
        $restaurant = $this->restaurant();
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);

        return [$restaurant, $owner];
    }
}
