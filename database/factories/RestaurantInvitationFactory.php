<?php

namespace Database\Factories;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\RestaurantInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RestaurantInvitation>
 */
class RestaurantInvitationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'role' => RestaurantRole::Viewer,
            'token_digest' => hash('sha256', random_bytes(32)),
            'expires_at' => now()->addDays(2),
        ];
    }
}
