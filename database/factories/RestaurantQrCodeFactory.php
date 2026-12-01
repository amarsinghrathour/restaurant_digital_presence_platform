<?php

namespace Database\Factories;

use App\Domain\Restaurants\RestaurantQrDestination;
use App\Models\RestaurantQrCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RestaurantQrCode> */
class RestaurantQrCodeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'destination' => RestaurantQrDestination::DefaultMenu,
        ];
    }
}
