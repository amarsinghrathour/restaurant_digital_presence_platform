<?php

namespace Database\Seeders;

use App\Models\RestaurantPlan;
use Illuminate\Database\Seeder;

class RestaurantPlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Starter', 'slug' => 'starter', 'position' => 1,
                'description' => 'Core tools for a single restaurant location.',
                'max_menus' => 3, 'max_dishes' => 100, 'max_staff' => 3,
                'max_qr_codes' => 5, 'max_custom_domains' => 0,
            ],
            [
                'name' => 'Growth', 'slug' => 'growth', 'position' => 2,
                'description' => 'Expanded capacity and one custom domain.',
                'max_menus' => 10, 'max_dishes' => 500, 'max_staff' => 15,
                'max_qr_codes' => 50, 'max_custom_domains' => 1,
            ],
            [
                'name' => 'Enterprise', 'slug' => 'enterprise', 'position' => 3,
                'description' => 'Flexible capacity for larger restaurant groups.',
                'max_menus' => null, 'max_dishes' => null, 'max_staff' => null,
                'max_qr_codes' => null, 'max_custom_domains' => null,
            ],
        ];

        foreach ($plans as $plan) {
            RestaurantPlan::firstOrCreate(['slug' => $plan['slug']], $plan + ['active' => true]);
        }
    }
}
