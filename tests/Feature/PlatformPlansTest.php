<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformPlansTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_edit_a_plan_and_assign_it_with_usage_visible(): void
    {
        $admin = $this->platformAdmin();
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $growth = RestaurantPlan::query()->where('slug', 'growth')->firstOrFail();

        $this->actingAs($admin, 'platform')->get('/platform/plans')
            ->assertOk()->assertSee('Plans and limits')->assertSee('Billing and payment collection are disabled')
            ->assertSee('Premium service features')->assertSee('Show item preparation status to guests');

        $this->post(route('platform.admin.plans.save'), $this->planForm([
            'plan_id' => $growth->id,
            'name' => $growth->name,
            'slug' => $growth->slug,
            'position' => $growth->position,
            'max_menus' => 12,
            'active' => 1,
        ]))->assertRedirect(route('platform.admin.plans'))->assertSessionHasNoErrors();

        $this->post(route('platform.admin.plans.assign'), [
            'restaurant_id' => $restaurant->id,
            'plan_id' => $growth->id,
        ])->assertRedirect(route('platform.admin.plans', ['restaurant_id' => $restaurant->id]))
            ->assertSessionHasNoErrors();

        $this->get(route('platform.admin.plans', ['restaurant_id' => $restaurant->id]))
            ->assertOk()->assertSee('1 / 12')->assertSee('Assigned plan:');

        $this->assertSame($growth->id, $restaurant->fresh()->restaurant_plan_id);
        $this->assertDatabaseHas('restaurant_audit_entries', [
            'restaurant_id' => $restaurant->id,
            'actor_id' => $admin->id,
            'action' => 'restaurant.plan_assigned',
        ]);
    }

    public function test_plan_assignment_keeps_its_snapshot_until_the_platform_reassigns_it(): void
    {
        $admin = $this->platformAdmin();
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $plan = RestaurantPlan::factory()->create([
            'name' => 'Growth Original',
            'description' => 'Original offer',
            'max_menus' => 8,
            'features' => ['table_management' => true, 'guest_ordering' => true],
        ]);
        $this->actingAs($admin, 'platform');

        $this->post(route('platform.admin.plans.assign'), [
            'restaurant_id' => $restaurant->id,
            'plan_id' => $plan->id,
        ])->assertSessionHasNoErrors();

        $originalSnapshot = $restaurant->fresh()->restaurant_plan_snapshot;
        $originalExpiry = $restaurant->fresh()->plan_expires_at;
        $this->assertSame('Growth Original', $originalSnapshot['name']);
        $this->assertSame(8, $originalSnapshot['max_menus']);
        $this->assertSame(30, $originalSnapshot['duration_days']);
        $this->assertTrue($originalSnapshot['features']['table_management']);
        $this->assertTrue($originalSnapshot['features']['guest_ordering']);

        $this->post(route('platform.admin.plans.save'), $this->planForm([
            'plan_id' => $plan->id,
            'name' => 'Growth Revised',
            'slug' => $plan->slug,
            'description' => 'Revised offer',
            'max_menus' => 4,
            'duration_days' => 120,
            'features' => ['table_management' => 1, 'guest_ordering' => 1, 'order_receipts' => 1],
        ]))->assertSessionHasNoErrors();

        $this->assertSame($originalSnapshot, $restaurant->fresh()->restaurant_plan_snapshot);
        $this->assertTrue($restaurant->fresh()->plan_expires_at->equalTo($originalExpiry));
        $this->get(route('platform.admin.plans', ['restaurant_id' => $restaurant->id]))
            ->assertOk()->assertSee('Growth Original')->assertSee('1 / 8');

        $this->post(route('platform.admin.plans.assign'), [
            'restaurant_id' => $restaurant->id,
            'plan_id' => $plan->id,
        ])->assertSessionHasNoErrors();

        $newSnapshot = $restaurant->fresh()->restaurant_plan_snapshot;
        $this->assertSame('Growth Revised', $newSnapshot['name']);
        $this->assertSame('Revised offer', $newSnapshot['description']);
        $this->assertSame(4, $newSnapshot['max_menus']);
        $this->assertSame(120, $newSnapshot['duration_days']);
        $this->assertTrue($newSnapshot['features']['order_receipts']);
        $this->assertNotSame($originalSnapshot['assigned_at'], $newSnapshot['assigned_at']);
    }

    public function test_platform_admin_cannot_grant_dependent_features_without_required_features(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform');

        $this->post(route('platform.admin.plans.save'), $this->planForm([
            'features' => ['guest_ordering' => 1],
        ]))->assertSessionHasErrors('features.guest_ordering');

        $this->post(route('platform.admin.plans.save'), $this->planForm([
            'features' => ['table_management' => 1, 'guest_ordering' => 1, 'kitchen_display' => 1],
        ]))->assertSessionHasNoErrors();
    }

    public function test_feature_entitlements_participate_in_plan_upgrade_and_downgrade_comparisons(): void
    {
        $currentPlan = RestaurantPlan::factory()->create([
            'max_menus' => 5,
            'features' => ['table_management' => true, 'guest_ordering' => true],
        ]);
        $upgradePlan = RestaurantPlan::factory()->create([
            'max_menus' => 5,
            'features' => ['table_management' => true, 'guest_ordering' => true, 'kitchen_display' => true],
        ]);
        $downgradePlan = RestaurantPlan::factory()->create([
            'max_menus' => 4,
            'features' => [],
        ]);

        $this->assertTrue($upgradePlan->isHigherCapacityThan($currentPlan->assignmentSnapshot()));
        $this->assertFalse($currentPlan->isHigherCapacityThan($upgradePlan->assignmentSnapshot()));
        $this->assertTrue($downgradePlan->isLowerCapacityThan($currentPlan->assignmentSnapshot()));
        $this->assertFalse($currentPlan->isLowerCapacityThan($downgradePlan->assignmentSnapshot()));
    }

    public function test_platform_admin_can_create_an_unlimited_plan_without_enabling_payments(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform')->get('/platform/plans')->assertOk();

        $this->post(route('platform.admin.plans.save'), $this->planForm([
            'name' => 'Custom Unlimited',
            'slug' => '',
            'description' => 'Assigned by the platform team',
            'max_menus' => '',
            'max_dishes' => '',
            'max_staff' => '',
            'max_qr_codes' => '',
            'max_custom_domains' => '',
            'active' => 1,
        ]))->assertRedirect(route('platform.admin.plans'))->assertSessionHasNoErrors();

        $plan = RestaurantPlan::query()->where('slug', 'custom-unlimited')->firstOrFail();
        $this->assertNull($plan->max_menus);
        $this->assertNull($plan->max_dishes);
        $this->assertNull($plan->max_staff);
        $this->assertNull($plan->max_qr_codes);
        $this->assertNull($plan->max_custom_domains);

        $this->post(route('platform.admin.plans.save'), $this->planForm([
            'name' => 'Overlong slug',
            'slug' => str_repeat('a', 81),
        ]))->assertSessionHasErrors('slug');
    }

    public function test_starter_plan_slug_and_active_state_are_protected_while_limits_remain_editable(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform')->get('/platform/plans')->assertOk();
        $starter = RestaurantPlan::query()->where('slug', 'starter')->firstOrFail();

        $this->post(route('platform.admin.plans.save'), $this->planForm([
            'plan_id' => $starter->id,
            'name' => $starter->name,
            'slug' => 'starter-renamed',
            'position' => $starter->position,
            'active' => 1,
        ]))->assertSessionHasErrors('slug');

        $this->post(route('platform.admin.plans.save'), $this->planForm([
            'plan_id' => $starter->id,
            'name' => $starter->name,
            'slug' => 'starter',
            'position' => $starter->position,
            'active' => 0,
        ]))->assertSessionHasErrors('active');

        $this->post(route('platform.admin.plans.save'), $this->planForm([
            'plan_id' => $starter->id,
            'name' => $starter->name,
            'slug' => 'starter',
            'position' => $starter->position,
            'max_menus' => 4,
            'active' => 1,
        ]))->assertSessionHasNoErrors();

        $starter->refresh();
        $this->assertSame('starter', $starter->slug);
        $this->assertTrue($starter->active);
        $this->assertSame(4, $starter->max_menus);

        $restaurant = Restaurant::create(['name' => 'Starter Tenant', 'slug' => 'starter-tenant']);
        $this->assertSame($starter->id, $restaurant->restaurant_plan_id);
        $this->assertTrue($restaurant->plan->active);
    }

    public function test_inactive_plans_cannot_be_assigned_and_non_platform_users_cannot_mutate_plans(): void
    {
        $admin = $this->platformAdmin();
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $inactive = RestaurantPlan::factory()->create(['active' => false]);
        $this->actingAs($admin, 'platform')->get('/platform/plans')->assertOk();

        $this->post(route('platform.admin.plans.assign'), [
            'restaurant_id' => $restaurant->id,
            'plan_id' => $inactive->id,
        ])->assertSessionHasErrors('plan_id');
        $this->assertNotSame($inactive->id, $restaurant->fresh()->restaurant_plan_id);

        $admin->forceFill(['is_platform_admin' => false])->save();
        $this->actingAs($admin->fresh(), 'platform')
            ->post(route('platform.admin.plans.save'), $this->planForm())
            ->assertForbidden();
    }

    /** @return array<string, mixed> */
    private function planForm(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test plan',
            'slug' => 'test-plan',
            'description' => '',
            'position' => 20,
            'duration_days' => 30,
            'max_menus' => 3,
            'max_dishes' => '',
            'max_staff' => '',
            'max_qr_codes' => '',
            'max_custom_domains' => 0,
            'features' => [],
            'active' => 1,
        ], $overrides);
    }

    private function platformAdmin(): User
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $admin->saveAppAuthenticationSecret('testing-platform-secret');

        return $admin;
    }
}
