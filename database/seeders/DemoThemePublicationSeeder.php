<?php

namespace Database\Seeders;

use App\Domain\Restaurants\RestaurantRole;
use App\Domain\Themes\ManageRestaurantTheme;
use App\Models\Restaurant;
use Illuminate\Database\Seeder;

class DemoThemePublicationSeeder extends Seeder
{
    public function run(ManageRestaurantTheme $studio): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $restaurant = Restaurant::where('slug', 'tableleaf-demo')->whereNull('published_at')->whereNull('theme_draft')->first();
        $owner = $restaurant?->users()->wherePivot('role', RestaurantRole::Owner->value)->first();
        if ($restaurant === null || $owner === null) {
            return;
        }

        $studio->publish($restaurant, $owner, (int) $restaurant->theme_revision, [
            'preset' => 'garden',
            'description' => 'Seasonal plates and good coffee.',
        ]);
    }
}
