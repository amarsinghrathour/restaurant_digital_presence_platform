<?php

namespace Database\Seeders;

use App\Domain\Restaurants\RestaurantPageType;
use App\Models\Restaurant;
use App\Models\RestaurantSitePage;
use App\Models\RestaurantSiteProfile;
use Illuminate\Database\Seeder;

class DemoRestaurantWebsiteSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $restaurant = Restaurant::firstOrCreate(['slug' => 'tableleaf-demo'], [
            'name' => 'The Green Room',
            'published_at' => now(),
        ]);
        $category = $restaurant->categories()->firstOrCreate(['name' => 'Lunch']);
        $restaurant->items()->firstOrCreate([
            'menu_category_id' => $category->id,
            'name' => 'Roasted tomato toast',
        ], [
            'description' => 'Sourdough with slow-roasted tomato and fresh basil.',
            'price_minor' => 24000,
            'food_type' => 'vegan',
            'dietary_labels' => ['Plant-based'],
            'allergens' => ['Wheat'],
            'available' => true,
            'featured' => true,
        ]);

        RestaurantSiteProfile::firstOrCreate(['restaurant_id' => $restaurant->id], [
            'intro' => 'Seasonal plates and good coffee.',
            'cuisines' => ['Contemporary'],
            'opening_hours' => ['monday' => ['opens' => '09:00', 'closes' => '18:00']],
        ]);

        RestaurantSitePage::firstOrCreate([
            'restaurant_id' => $restaurant->id,
            'type' => RestaurantPageType::About,
        ], [
            'title' => 'About our café',
            'body' => 'Tableleaf Demo serves a small seasonal menu.',
            'enabled' => true,
        ]);
    }
}
