<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantServiceFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_opt_in_to_features_granted_by_the_assigned_plan(): void
    {
        [$restaurant, $owner] = $this->restaurantWithPlan([
            'table_management' => true,
            'guest_ordering' => true,
            'kitchen_display' => true,
        ]);

        $this->actingAs($owner, 'web')->get(route('workspace.features.edit', $restaurant->slug))
            ->assertOk()->assertSee('Ordering features')->assertSee('Your plan\'s service features')
            ->assertSee('Show orders in the kitchen workspace')
            ->assertSee('after a guest requests the bill')
            ->assertSee('New orders go straight to the kitchen')
            ->assertSee('pay your staff at the restaurant');

        $this->put(route('workspace.features.update', $restaurant->slug), [
            'features' => [
                'table_management' => 1,
                'guest_ordering' => 1,
                'kitchen_display' => 1,
            ],
            'upi_vpa' => 'harbor@okaxis',
            'upi_payment_validity_minutes' => 30,
        ])->assertRedirect(route('workspace.features.edit', $restaurant->slug))->assertSessionHasNoErrors();

        $restaurant = $restaurant->fresh();
        $this->assertTrue($restaurant->serviceFeatureEnabled('table_management'));
        $this->assertTrue($restaurant->serviceFeatureEnabled('guest_ordering'));
        $this->assertTrue($restaurant->serviceFeatureEnabled('kitchen_display'));
        $this->assertFalse($restaurant->serviceFeatureEnabled('order_receipts'));
        $this->assertSame('harbor@okaxis', $restaurant->upi_vpa);
        $this->assertSame(30, $restaurant->upi_payment_validity_minutes);
    }

    public function test_restaurant_cannot_enable_a_feature_not_in_its_plan(): void
    {
        [$restaurant, $owner] = $this->restaurantWithPlan(['table_management' => true]);

        $this->actingAs($owner, 'web')->put(route('workspace.features.update', $restaurant->slug), [
            'features' => [
                'table_management' => 1,
                'guest_ordering' => 1,
            ],
            'upi_vpa' => 'harbor@okaxis',
            'upi_payment_validity_minutes' => 15,
        ])->assertSessionHasErrors('features.guest_ordering');

        $this->assertSame([], $restaurant->fresh()->feature_preferences ?? []);
        $this->assertFalse($restaurant->fresh()->serviceFeatureEnabled('guest_ordering'));
        $this->assertNull($restaurant->fresh()->upi_vpa);
    }

    public function test_upi_settings_validate_vpa_validity_and_inr_currency(): void
    {
        [$restaurant, $owner] = $this->restaurantWithPlan([
            'table_management' => true,
            'guest_ordering' => true,
        ]);
        $url = route('workspace.features.update', $restaurant->slug);
        $features = ['features' => ['table_management' => 1, 'guest_ordering' => 1]];

        $this->actingAs($owner, 'web')->from(route('workspace.features.edit', $restaurant->slug))->put($url, [
            ...$features,
            'upi_vpa' => 'not-a-vpa',
            'upi_payment_validity_minutes' => 121,
        ])->assertSessionHasErrors(['upi_vpa', 'upi_payment_validity_minutes']);

        $restaurant->forceFill(['currency' => 'USD'])->save();
        $this->from(route('workspace.features.edit', $restaurant->slug))->put($url, [
            ...$features,
            'upi_vpa' => 'harbor@okaxis',
            'upi_payment_validity_minutes' => 15,
        ])->assertSessionHasErrors('upi_vpa');

        $this->assertNull($restaurant->fresh()->upi_vpa);
    }

    public function test_guest_ordering_cannot_be_enabled_without_table_management(): void
    {
        [$restaurant, $owner] = $this->restaurantWithPlan([
            'table_management' => true,
            'guest_ordering' => true,
        ]);

        $this->actingAs($owner, 'web')->put(route('workspace.features.update', $restaurant->slug), [
            'features' => [
                'table_management' => 0,
                'guest_ordering' => 1,
            ],
        ])->assertSessionHasErrors('features.guest_ordering');

        $this->assertFalse($restaurant->fresh()->serviceFeatureEnabled('table_management'));
        $this->assertFalse($restaurant->fresh()->serviceFeatureEnabled('guest_ordering'));
    }

    public function test_only_restaurant_owner_or_manager_can_manage_feature_preferences(): void
    {
        [$restaurant] = $this->restaurantWithPlan(['table_management' => true]);
        $menuEditor = User::factory()->create();
        $restaurant->users()->attach($menuEditor, ['role' => RestaurantRole::MenuEditor->value]);

        $this->actingAs($menuEditor, 'web')->get(route('workspace.features.edit', $restaurant->slug))->assertForbidden();
        $this->put(route('workspace.features.update', $restaurant->slug), [
            'features' => ['table_management' => 1],
        ])->assertForbidden();

        $this->assertFalse($restaurant->fresh()->serviceFeatureEnabled('table_management'));
    }

    public function test_unentitled_restaurant_sees_features_as_unavailable(): void
    {
        [$restaurant, $owner] = $this->restaurantWithPlan([]);

        $this->actingAs($owner, 'web')->get(route('workspace.features.edit', $restaurant->slug))
            ->assertOk()->assertSee('Premium features are not enabled')->assertSee('Not included');

        $this->assertFalse($restaurant->fresh()->serviceFeatureEnabled('table_management'));
    }

    /** @param array<string, bool> $features
     *  @return array{Restaurant, User} */
    private function restaurantWithPlan(array $features): array
    {
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $plan = RestaurantPlan::factory()->create(['features' => $features]);
        $restaurant->plan()->associate($plan);
        $restaurant->save();
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);

        return [$restaurant->fresh(), $owner];
    }
}
