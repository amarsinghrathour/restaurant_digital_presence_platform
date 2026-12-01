<?php

namespace Database\Factories;

use App\Models\Restaurant;
use App\Models\RestaurantSiteImage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<RestaurantSiteImage> */
class RestaurantSiteImageFactory extends Factory
{
    protected $model = RestaurantSiteImage::class;

    public function forRestaurant(Restaurant $restaurant): static
    {
        return $this->state(['restaurant_id' => $restaurant->id]);
    }

    public function definition(): array
    {
        return [
            'key' => (string) Str::ulid(),
            'kind' => 'cover',
            'alt' => fake()->sentence(4),
            'width' => 1200,
            'height' => 800,
            'position' => 0,
        ];
    }
}
