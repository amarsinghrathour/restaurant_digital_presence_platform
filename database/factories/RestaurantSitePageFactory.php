<?php

namespace Database\Factories;

use App\Domain\Restaurants\RestaurantPageType;
use App\Models\RestaurantSitePage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RestaurantSitePage> */
class RestaurantSitePageFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'type' => RestaurantPageType::About,
            'enabled' => true,
            'position' => 0,
            'title' => 'About',
            'body' => fake()->paragraph(),
        ];
    }
}
