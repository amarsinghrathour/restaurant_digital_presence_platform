<?php

namespace Database\Seeders;

use App\Domain\Restaurants\RestaurantQrDestination;
use App\Models\Restaurant;
use App\Models\RestaurantQrCode;
use Illuminate\Database\Seeder;

class DemoRestaurantQrSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $restaurant = Restaurant::where('slug', 'tableleaf-demo')->first();
        if ($restaurant === null) {
            return;
        }

        RestaurantQrCode::firstOrCreate([
            'restaurant_id' => $restaurant->id,
            'name' => 'Demo patio table',
        ], [
            'destination' => RestaurantQrDestination::Table,
            'table_label' => 'Patio 4',
        ]);
    }
}
