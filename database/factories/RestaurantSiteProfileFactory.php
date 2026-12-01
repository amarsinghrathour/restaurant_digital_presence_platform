<?php

namespace Database\Factories;

use App\Models\RestaurantSiteProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RestaurantSiteProfile> */
class RestaurantSiteProfileFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'intro' => fake()->sentence(),
            'address' => fake()->address(),
            'opening_hours' => ['monday' => ['opens' => '09:00', 'closes' => '18:00']],
        ];
    }
}
