<?php

namespace Database\Seeders;

use App\Domain\Restaurants\RestaurantQrDestination;
use App\Models\Restaurant;
use App\Models\RestaurantQrCode;
use App\Models\RestaurantTable;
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

        $table = RestaurantTable::query()->updateOrCreate([
            'restaurant_id' => $restaurant->id,
            'name' => 'Patio 4',
        ], [
            'active' => true,
            'position' => 4,
        ]);

        RestaurantQrCode::query()->updateOrCreate([
            'restaurant_id' => $restaurant->id,
            'name' => 'Demo patio table',
        ], [
            'destination' => RestaurantQrDestination::Table,
            'table_id' => $table->id,
            'table_label' => 'Patio 4',
        ]);
    }
}
