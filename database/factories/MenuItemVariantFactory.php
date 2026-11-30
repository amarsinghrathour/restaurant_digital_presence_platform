<?php

namespace Database\Factories;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MenuItemVariant> */
class MenuItemVariantFactory extends Factory
{
    /** @return array{name: string, price_minor: int} */
    public function definition(): array
    {
        return [
            'name' => fake()->word(),
            'price_minor' => fake()->numberBetween(100, 10000),
        ];
    }

    public function forItem(MenuItem $item): static
    {
        return $this->state(['restaurant_id' => $item->restaurant_id, 'menu_item_id' => $item->getKey()]);
    }
}
