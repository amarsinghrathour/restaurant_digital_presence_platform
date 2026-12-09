<?php

namespace Database\Seeders;

use App\Domain\Plans\RestaurantPlanFeatures;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use Illuminate\Database\Seeder;

class DemoRestaurantPremiumSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local', 'testing'), 403);

        $this->call(DemoRestaurantWebsiteSeeder::class);

        $features = array_fill_keys(array_keys(RestaurantPlanFeatures::definitions()), true);
        $plan = RestaurantPlan::query()->updateOrCreate(['slug' => 'tableleaf-demo-premium'], [
            'name' => 'Tableleaf Demo Premium',
            'description' => 'Demo access to all restaurant service features with unlimited capacity.',
            'position' => 100,
            'duration_days' => 3650,
            'max_menus' => null,
            'max_dishes' => null,
            'max_staff' => null,
            'max_qr_codes' => null,
            'max_custom_domains' => null,
            'features' => $features,
            'active' => true,
        ]);

        $restaurant = Restaurant::query()->where('slug', 'tableleaf-demo')->firstOrFail();
        $currentSnapshot = $restaurant->restaurant_plan_snapshot ?? [];
        $expectedSnapshot = $plan->assignmentSnapshot();
        unset($currentSnapshot['assigned_at'], $expectedSnapshot['assigned_at']);
        $currentSnapshot['features'] = RestaurantPlanFeatures::normalize($currentSnapshot['features'] ?? null);
        ksort($currentSnapshot);
        ksort($expectedSnapshot);

        if ($restaurant->restaurant_plan_id !== $plan->id
            || $currentSnapshot !== $expectedSnapshot
            || $restaurant->plan_expires_at === null
            || ! $restaurant->plan_expires_at->isFuture()) {
            $restaurant->restaurant_plan_id = $plan->id;
            $restaurant->restaurant_plan_snapshot = $plan->assignmentSnapshot();
            $restaurant->plan_expires_at = now()->addDays($plan->duration_days);
        }

        if (RestaurantPlanFeatures::normalize($restaurant->feature_preferences) !== $features) {
            $restaurant->feature_preferences = $features;
        }

        if ($restaurant->isDirty()) {
            $restaurant->save();
        }

        $this->call(DemoRestaurantQrSeeder::class);
    }
}
