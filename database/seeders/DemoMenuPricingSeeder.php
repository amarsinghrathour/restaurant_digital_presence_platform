<?php

namespace Database\Seeders;

use App\Domain\Pricing\Price;
use App\Domain\Pricing\UpdateRestaurantPrices;
use App\Models\Restaurant;
use Illuminate\Database\Seeder;

class DemoMenuPricingSeeder extends Seeder
{
    public function run(UpdateRestaurantPrices $pricing): void
    {
        $restaurant = Restaurant::where('slug', 'tableleaf-demo')->first();
        $item = $restaurant?->items()->oldest('id')->first();
        $owner = $restaurant?->users()->wherePivot('role', 'owner')->first();
        if ($item === null || $owner === null) {
            return;
        }

        if (! $item->variants()->where('name', 'Small')->exists()) {
            $pricing->createVariant($restaurant, $owner, $item->getKey(), 'Small', new Price(14900, 12900));
        }
    }
}
