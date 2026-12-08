<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\RestaurantPlanChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanChangeFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_restaurant_owner_can_request_upgrade_and_superadmin_can_approve_it_immediately(): void
    {
        $restaurant = $this->restaurantWithPlan('growth');
        $sourcePlanId = $restaurant->restaurant_plan_id;
        $owner = $this->member($restaurant, RestaurantRole::Owner);
        $upgrade = RestaurantPlan::query()->where('slug', 'enterprise')->firstOrFail();
        $this->actingAs($owner, 'web');

        $this->get(route('restaurant-plans.index', $restaurant->slug))
            ->assertOk()->assertSee('Your current plan')->assertSee('Request upgrade')->assertSee('Payments and renewals are handled outside Tableleaf.');
        $this->post(route('restaurant-plans.request', $restaurant->slug), [
            'plan_id' => $upgrade->id,
            'change_type' => 'upgrade',
        ])->assertRedirect(route('restaurant-plans.index', $restaurant->slug));

        $change = RestaurantPlanChange::query()->sole();
        $this->assertSame('pending', $change->status);
        $this->assertSame('upgrade', $change->change_type);
        $this->assertSame($restaurant->restaurant_plan_id, $change->source_plan_id);
        $this->assertSame($restaurant->restaurant_plan_id, $restaurant->fresh()->restaurant_plan_id);
        $this->post(route('restaurant-plans.request', $restaurant->slug), [
            'plan_id' => $upgrade->id,
            'change_type' => 'upgrade',
        ])->assertSessionHasErrors('plan_id');
        $this->assertDatabaseCount('restaurant_plan_changes', 1);

        $admin = $this->platformAdmin();
        $this->actingAs($admin, 'platform')->get(route('platform.admin.plan-changes.index'))
            ->assertOk()->assertSee('Plan change inbox')->assertSee('Harbor Table')->assertSee('Approve upgrade');
        $this->post(route('platform.admin.plan-changes.approve', $change->id))->assertRedirect();

        $restaurant->refresh();
        $change->refresh();
        $this->assertSame($upgrade->id, $restaurant->restaurant_plan_id);
        $this->assertSame('Enterprise', $restaurant->restaurant_plan_snapshot['name']);
        $this->assertSame('approved', $change->status);
        $this->assertSame($sourcePlanId, $change->source_plan_id);
        $this->assertTrue($restaurant->plan_expires_at->isFuture());
    }

    public function test_superadmin_rejection_keeps_the_current_assignment_and_shares_a_reason(): void
    {
        $restaurant = $this->restaurantWithPlan('growth');
        $owner = $this->member($restaurant, RestaurantRole::Owner);
        $upgrade = RestaurantPlan::query()->where('slug', 'enterprise')->firstOrFail();
        $this->actingAs($owner, 'web')->post(route('restaurant-plans.request', $restaurant->slug), [
            'plan_id' => $upgrade->id,
            'change_type' => 'upgrade',
        ]);
        $change = RestaurantPlanChange::query()->sole();
        $snapshot = $restaurant->fresh()->restaurant_plan_snapshot;

        $this->actingAs($this->platformAdmin(), 'platform')->post(route('platform.admin.plan-changes.reject', $change->id), [
            'reason' => 'Please confirm the external purchase first.',
        ])->assertRedirect();

        $this->assertSame('rejected', $change->fresh()->status);
        $this->assertSame('Please confirm the external purchase first.', $change->fresh()->rejection_reason);
        $this->assertSame($snapshot, $restaurant->fresh()->restaurant_plan_snapshot);
        $this->assertSame('growth', $restaurant->fresh()->planSnapshot()['slug']);
        $this->actingAs($owner, 'web')->get(route('restaurant-plans.index', $restaurant->slug))
            ->assertOk()->assertSee('Previous request decision')->assertSee('Please confirm the external purchase first.');
    }

    public function test_approved_downgrade_waits_until_expiry_then_activates_the_frozen_offer(): void
    {
        $restaurant = $this->restaurantWithPlan('growth');
        $restaurant->forceFill(['plan_expires_at' => now()->addDays(5)->startOfSecond()])->save();
        $owner = $this->member($restaurant, RestaurantRole::Owner);
        $starter = RestaurantPlan::query()->where('slug', 'starter')->firstOrFail();

        $this->actingAs($owner, 'web')->post(route('restaurant-plans.request', $restaurant->slug), [
            'plan_id' => $starter->id,
            'change_type' => 'downgrade',
        ])->assertRedirect();
        $change = RestaurantPlanChange::query()->sole();
        $this->assertNull($change->target_plan_snapshot);
        $currentPlanId = $restaurant->restaurant_plan_id;

        $this->actingAs($this->platformAdmin(), 'platform')->post(route('platform.admin.plan-changes.approve', $change->id))
            ->assertRedirect();
        $change->refresh();
        $this->assertSame('scheduled', $change->status);
        $this->assertTrue($change->effective_at->equalTo($restaurant->plan_expires_at));
        $this->assertNotNull($change->target_plan_snapshot);

        $frozenName = $change->target_plan_snapshot['name'];
        $starter->update(['name' => 'Starter Catalog Revised']);
        $this->assertSame($currentPlanId, $restaurant->fresh()->restaurant_plan_id);

        $this->travelTo($change->effective_at);
        $this->artisan('plans:activate-scheduled')->assertSuccessful();
        $this->travelBack();

        $restaurant->refresh();
        $change->refresh();
        $this->assertSame($starter->id, $restaurant->restaurant_plan_id);
        $this->assertSame($frozenName, $restaurant->restaurant_plan_snapshot['name']);
        $this->assertSame('applied', $change->status);
        $this->assertTrue($restaurant->plan_expires_at->equalTo($change->effective_at->copy()->addDays($change->target_plan_snapshot['duration_days'])));
    }

    public function test_upgrade_and_downgrade_requests_require_active_known_terms_and_only_one_request(): void
    {
        $restaurant = $this->restaurantWithPlan('growth');
        $owner = $this->member($restaurant, RestaurantRole::Owner);
        $starter = RestaurantPlan::query()->where('slug', 'starter')->firstOrFail();
        $enterprise = RestaurantPlan::query()->where('slug', 'enterprise')->firstOrFail();
        $restaurant->forceFill(['plan_expires_at' => null])->save();
        $this->actingAs($owner, 'web');

        $this->post(route('restaurant-plans.request', $restaurant->slug), [
            'plan_id' => $starter->id,
            'change_type' => 'downgrade',
        ])->assertSessionHasErrors('plan_id');
        $this->assertDatabaseCount('restaurant_plan_changes', 0);

        $restaurant->forceFill(['plan_expires_at' => now()->subSecond()])->save();
        $this->post(route('restaurant-plans.request', $restaurant->slug), [
            'plan_id' => $enterprise->id,
            'change_type' => 'upgrade',
        ])->assertSessionHasErrors('plan_id');
        $this->assertDatabaseCount('restaurant_plan_changes', 0);
    }

    public function test_plan_requests_are_tenant_scoped_and_limited_to_owner_or_manager(): void
    {
        $restaurant = $this->restaurantWithPlan('growth');
        $otherRestaurant = $this->restaurantWithPlan('growth', 'Other Table', 'other-table');
        $otherOwner = $this->member($otherRestaurant, RestaurantRole::Owner);
        $enterprise = RestaurantPlan::query()->where('slug', 'enterprise')->firstOrFail();
        $this->actingAs($otherOwner, 'web')
            ->get(route('restaurant-plans.index', $restaurant->slug))->assertNotFound();
        $this->post(route('restaurant-plans.request', $restaurant->slug), [
            'plan_id' => $enterprise->id,
            'change_type' => 'upgrade',
        ])->assertNotFound();

        $viewer = $this->member($restaurant, RestaurantRole::Viewer);
        $this->actingAs($viewer, 'web')->get(route('restaurant-plans.index', $restaurant->slug))->assertForbidden();
        $this->post(route('restaurant-plans.request', $restaurant->slug), [
            'plan_id' => $enterprise->id,
            'change_type' => 'upgrade',
        ])->assertForbidden();
        $this->assertDatabaseCount('restaurant_plan_changes', 0);
    }

    public function test_direct_platform_assignment_cancels_a_pending_request(): void
    {
        $restaurant = $this->restaurantWithPlan('growth');
        $owner = $this->member($restaurant, RestaurantRole::Owner);
        $enterprise = RestaurantPlan::query()->where('slug', 'enterprise')->firstOrFail();
        $this->actingAs($owner, 'web')->post(route('restaurant-plans.request', $restaurant->slug), [
            'plan_id' => $enterprise->id,
            'change_type' => 'upgrade',
        ]);
        $change = RestaurantPlanChange::query()->sole();

        $this->actingAs($this->platformAdmin(), 'platform')->post(route('platform.admin.plans.assign'), [
            'restaurant_id' => $restaurant->id,
            'plan_id' => $restaurant->restaurant_plan_id,
        ])->assertRedirect();

        $this->assertSame(RestaurantPlanChange::STATUS_CANCELLED, $change->fresh()->status);
        $this->assertSame($restaurant->restaurant_plan_id, $change->fresh()->source_plan_id);
    }

    public function test_platform_review_routes_require_superadmin_status_and_configured_mfa(): void
    {
        $restaurant = $this->restaurantWithPlan('growth');
        $owner = $this->member($restaurant, RestaurantRole::Owner);
        $enterprise = RestaurantPlan::query()->where('slug', 'enterprise')->firstOrFail();
        $this->actingAs($owner, 'web')->post(route('restaurant-plans.request', $restaurant->slug), [
            'plan_id' => $enterprise->id,
            'change_type' => 'upgrade',
        ]);
        $change = RestaurantPlanChange::query()->sole();
        $this->actingAs(User::factory()->create(), 'platform')
            ->post(route('platform.admin.plan-changes.approve', $change->id))->assertForbidden();
        $this->assertSame('pending', $change->fresh()->status);

        $admin = $this->platformAdmin();
        config()->set('platform.mfa_required', true);
        $this->actingAs($admin, 'platform')
            ->get(route('platform.admin.plan-changes.index'))
            ->assertRedirect('/platform/multi-factor-authentication/set-up');
    }

    private function restaurantWithPlan(string $planSlug, string $name = 'Harbor Table', string $slug = 'harbor-table'): Restaurant
    {
        $restaurant = Restaurant::create(['name' => $name, 'slug' => $slug]);
        $plan = RestaurantPlan::query()->where('slug', $planSlug)->firstOrFail();
        $restaurant->forceFill(['restaurant_plan_id' => $plan->id])->save();

        return $restaurant->fresh();
    }

    private function member(Restaurant $restaurant, RestaurantRole $role): User
    {
        $user = User::factory()->create();
        $restaurant->users()->attach($user, ['role' => $role->value]);

        return $user;
    }

    private function platformAdmin(): User
    {
        return User::factory()->create(['is_platform_admin' => true]);
    }
}
