<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantTableManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_table_routes_fail_closed_without_a_plan_grant_or_restaurant_opt_in(): void
    {
        [$restaurant, $owner] = $this->restaurantWithTableGrant(enabledForRestaurant: false);

        $this->actingAs($owner, 'web')
            ->get(route('restaurant-tables.index', $restaurant->slug))
            ->assertForbidden();

        $restaurant->forceFill(['feature_preferences' => ['table_management' => true]])->save();
        $restaurant->restaurant_plan_snapshot = array_merge($restaurant->planSnapshot(), [
            'features' => array_fill_keys([
                'table_management', 'guest_ordering', 'kitchen_display', 'customer_order_tracking', 'order_receipts',
            ], false),
        ]);
        $restaurant->save();

        $this->get(route('restaurant-tables.index', $restaurant->slug))->assertForbidden();
        $this->post(route('restaurant-tables.store', $restaurant->slug), ['name' => 'Table 1'])->assertForbidden();
        $this->assertDatabaseCount('restaurant_tables', 0);
    }

    public function test_owner_and_manager_can_create_edit_pause_and_reactivate_tables(): void
    {
        [$restaurant, $owner] = $this->restaurantWithTableGrant();
        $manager = $this->member($restaurant, RestaurantRole::Manager);

        $this->actingAs($owner, 'web')->get(route('restaurant-tables.index', $restaurant->slug))
            ->assertOk()->assertSee('Dining tables')->assertSee('Add a table');
        $this->post(route('restaurant-tables.store', $restaurant->slug), [
            'name' => 'Patio 4',
            'position' => 2,
        ])->assertRedirect(route('restaurant-tables.index', $restaurant->slug));

        $table = RestaurantTable::query()->where('restaurant_id', $restaurant->id)->sole();
        $this->assertNotEmpty($table->public_key);
        $this->assertDatabaseHas('restaurant_audit_entries', [
            'restaurant_id' => $restaurant->id,
            'actor_id' => $owner->id,
            'action' => 'restaurant.table_created',
        ]);

        $this->actingAs($manager, 'web')->patch(route('restaurant-tables.update', [$restaurant->slug, $table->id]), [
            'name' => 'Patio 5',
            'position' => 1,
        ])->assertRedirect(route('restaurant-tables.index', $restaurant->slug));
        $this->assertSame('Patio 5', $table->fresh()->name);
        $this->assertSame(1, $table->fresh()->position);

        $this->patch(route('restaurant-tables.active', [$restaurant->slug, $table->id]), ['active' => 0])
            ->assertRedirect(route('restaurant-tables.index', $restaurant->slug));
        $this->assertFalse($table->fresh()->active);
        $this->patch(route('restaurant-tables.active', [$restaurant->slug, $table->id]), ['active' => 1])
            ->assertRedirect(route('restaurant-tables.index', $restaurant->slug));
        $this->assertTrue($table->fresh()->active);
    }

    public function test_editors_and_viewers_cannot_manage_restaurant_tables(): void
    {
        [$restaurant, $owner] = $this->restaurantWithTableGrant();
        $table = $restaurant->tables()->create(['name' => 'Dining Room 1']);

        foreach ([RestaurantRole::MenuEditor, RestaurantRole::PricingManager, RestaurantRole::Viewer] as $role) {
            $member = $this->member($restaurant, $role);
            $this->actingAs($member, 'web')
                ->get(route('restaurant-tables.index', $restaurant->slug))
                ->assertForbidden();
            $this->post(route('restaurant-tables.store', $restaurant->slug), ['name' => 'Forbidden'])
                ->assertForbidden();
            $this->patch(route('restaurant-tables.update', [$restaurant->slug, $table->id]), [
                'name' => 'Forbidden',
                'position' => 0,
            ])->assertForbidden();
        }

        $this->assertSame('Dining Room 1', $table->fresh()->name);
    }

    public function test_expired_plan_disables_table_service_even_when_the_snapshot_grants_it(): void
    {
        [$restaurant, $owner] = $this->restaurantWithTableGrant();
        $restaurant->forceFill(['plan_expires_at' => now()->subSecond()])->save();

        $this->assertFalse($restaurant->fresh()->serviceFeatureEnabled('table_management'));
        $this->actingAs($owner, 'web')
            ->get(route('restaurant-tables.index', $restaurant->slug))
            ->assertForbidden();
    }

    public function test_table_ids_are_tenant_scoped_and_names_must_be_unique(): void
    {
        [$restaurant, $owner] = $this->restaurantWithTableGrant();
        [$otherRestaurant] = $this->restaurantWithTableGrant('other');
        $foreignTable = $otherRestaurant->tables()->create(['name' => 'Other Room']);
        $table = $restaurant->tables()->create(['name' => 'Room 1']);

        $this->actingAs($owner, 'web')->patch(route('restaurant-tables.update', [$restaurant->slug, $foreignTable->id]), [
            'name' => 'Stolen table',
            'position' => 0,
        ])->assertNotFound();
        $this->patch(route('restaurant-tables.active', [$restaurant->slug, $foreignTable->id]), ['active' => 0])
            ->assertNotFound();
        $this->post(route('restaurant-tables.store', $restaurant->slug), [
            'name' => $table->name,
            'position' => 1,
        ])->assertSessionHasErrors('name');

        $this->assertDatabaseHas('restaurant_tables', ['id' => $foreignTable->id, 'restaurant_id' => $otherRestaurant->id, 'active' => true]);
        $this->assertDatabaseCount('restaurant_tables', 2);
    }

    private function restaurantWithTableGrant(string $slug = 'harbor-table', bool $enabledForRestaurant = true): array
    {
        $plan = RestaurantPlan::factory()->create([
            'features' => ['table_management' => true],
        ]);
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => $slug]);
        $restaurant->plan()->associate($plan);
        $restaurant->restaurant_plan_snapshot = $plan->assignmentSnapshot();
        $restaurant->feature_preferences = $enabledForRestaurant ? ['table_management' => true] : [];
        $restaurant->save();
        $owner = $this->member($restaurant, RestaurantRole::Owner);

        return [$restaurant->fresh(), $owner];
    }

    private function member(Restaurant $restaurant, RestaurantRole $role): User
    {
        $user = User::factory()->create();
        $restaurant->users()->attach($user, ['role' => $role->value]);

        return $user;
    }
}
