<?php

namespace Database\Factories;

use App\Models\RestaurantOrder;
use App\Models\RestaurantTable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RestaurantOrder>
 */
class RestaurantOrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $table = RestaurantTable::factory()->create();

        return [
            'restaurant_id' => $table->restaurant_id,
            'restaurant_table_id' => $table->id,
            'menu_id' => null,
            'order_number' => (string) Str::ulid(),
            'request_token_hash' => fake()->unique()->sha256(),
            'status' => 'submitted',
            'menu_name' => 'Menu',
            'table_name' => $table->name,
            'currency' => $table->restaurant->currency,
            'subtotal_minor' => 1000,
            'total_minor' => 1000,
            'placed_at' => now(),
        ];
    }
}
