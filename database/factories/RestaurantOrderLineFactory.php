<?php

namespace Database\Factories;

use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RestaurantOrderLine>
 */
class RestaurantOrderLineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $order = RestaurantOrder::factory()->create();

        return [
            'restaurant_id' => $order->restaurant_id,
            'restaurant_order_id' => $order->id,
            'menu_name' => $order->menu_name,
            'category_name' => 'Main course',
            'item_name' => 'Sample dish',
            'quantity' => 1,
            'unit_price_minor' => 1000,
            'line_total_minor' => 1000,
        ];
    }
}
