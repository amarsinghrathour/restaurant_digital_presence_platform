<?php

namespace Database\Factories;

use App\Models\RestaurantPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RestaurantPlan>
 */
class RestaurantPlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'slug' => fake()->unique()->slug(2),
            'description' => fake()->sentence(),
            'position' => fake()->numberBetween(0, 100),
            'duration_days' => 30,
            'max_menus' => 4,
            'max_dishes' => 100,
            'max_staff' => 5,
            'max_qr_codes' => 10,
            'max_custom_domains' => 1,
            'active' => true,
        ];
    }
}
