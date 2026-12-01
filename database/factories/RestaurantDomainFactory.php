<?php

namespace Database\Factories;

use App\Models\RestaurantDomain;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RestaurantDomain>
 */
class RestaurantDomainFactory extends Factory
{
    protected $model = RestaurantDomain::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'domain' => fake()->unique()->domainName(),
            'verification_value_hash' => hash('sha256', fake()->uuid()),
            'verified_at' => now(),
            'tls_verified_at' => now(),
        ];
    }
}
