<?php

namespace Tests\Feature;

use App\Filament\Pages\Plans;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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
            ->assertOk()->assertSee('Plans and limits')->assertSee('Billing and payment collection are disabled');

        Livewire::test(Plans::class)
            ->call('editPlan', $growth->id)
            ->set('maxMenus', '12')
            ->call('savePlan')
            ->assertHasNoErrors();

        Livewire::test(Plans::class)
            ->update(
                calls: [['method' => 'assignPlan', 'params' => [], 'path' => '']],
                updates: [
                    'selectedRestaurantId' => (string) $restaurant->id,
                    'assignedPlanId' => (string) $growth->id,
                ],
            )
            ->assertHasNoErrors()
            ->assertSee('1 / 12')
            ->assertSee('Current plan: Growth');

        $this->assertSame($growth->id, $restaurant->fresh()->restaurant_plan_id);
        $this->assertDatabaseHas('restaurant_audit_entries', [
            'restaurant_id' => $restaurant->id,
            'actor_id' => $admin->id,
            'action' => 'restaurant.plan_assigned',
        ]);
    }

    public function test_platform_admin_can_create_an_unlimited_plan_without_enabling_payments(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform')->get('/platform/plans')->assertOk();

        Livewire::test(Plans::class)
            ->set('planName', 'Custom Unlimited')
            ->set('planDescription', 'Assigned by the platform team')
            ->set('maxMenus', '')
            ->set('maxDishes', '')
            ->set('maxStaff', '')
            ->set('maxQrCodes', '')
            ->set('maxCustomDomains', '')
            ->call('savePlan')
            ->assertHasNoErrors()
            ->assertSee('Custom Unlimited');

        $plan = RestaurantPlan::query()->where('slug', 'custom-unlimited')->firstOrFail();
        $this->assertNull($plan->max_menus);
        $this->assertNull($plan->max_dishes);
        $this->assertNull($plan->max_staff);
        $this->assertNull($plan->max_qr_codes);
        $this->assertNull($plan->max_custom_domains);

        Livewire::test(Plans::class)
            ->set('planName', 'Overlong slug')
            ->set('planSlug', str_repeat('a', 81))
            ->call('savePlan')
            ->assertHasErrors('planSlug');
    }

    public function test_starter_plan_slug_and_active_state_are_protected_while_limits_remain_editable(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform')->get('/platform/plans')->assertOk();
        $starter = RestaurantPlan::query()->where('slug', 'starter')->firstOrFail();

        Livewire::test(Plans::class)
            ->call('editPlan', $starter->id)
            ->set('planSlug', 'starter-renamed')
            ->call('savePlan')
            ->assertHasErrors('planSlug');

        Livewire::test(Plans::class)
            ->call('editPlan', $starter->id)
            ->set('planActive', false)
            ->call('savePlan')
            ->assertHasErrors('planActive');

        Livewire::test(Plans::class)
            ->call('editPlan', $starter->id)
            ->set('maxMenus', '4')
            ->call('savePlan')
            ->assertHasNoErrors();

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
        $component = Livewire::test(Plans::class)
            ->set('selectedRestaurantId', (string) $restaurant->id)
            ->set('assignedPlanId', (string) $inactive->id)
            ->call('assignPlan')
            ->assertHasErrors('assignedPlanId');

        $this->assertStringContainsString('Plans and limits', $component->html());
        $this->assertNotSame($inactive->id, $restaurant->fresh()->restaurant_plan_id);

        $admin->forceFill(['is_platform_admin' => false])->save();
        $this->actingAs($admin->fresh(), 'platform');
        $component->call('savePlan')->assertForbidden();
    }

    private function platformAdmin(): User
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $admin->saveAppAuthenticationSecret('testing-platform-secret');
        Filament::setCurrentPanel(Filament::getPanel('platform'));

        return $admin;
    }
}
