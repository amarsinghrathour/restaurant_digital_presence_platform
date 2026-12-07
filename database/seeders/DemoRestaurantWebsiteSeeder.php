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

        foreach ([
            ['name' => 'Tandoor & Grill', 'dish' => 'Tandoori Lamb Chops', 'description' => 'Ginger-garlic marinade over white-oak charcoal.', 'price_minor' => 38500, 'food_type' => 'non_vegetarian'],
            ['name' => 'Signature Curries', 'dish' => 'Smoked Dal Makhani', 'description' => 'Slow-smoked black lentils finished with cultured butter.', 'price_minor' => 24500, 'food_type' => 'vegetarian'],
            ['name' => 'Street & Chaat', 'dish' => 'Heirloom Burrata Chaat', 'description' => 'Creamy burrata, pomegranate and a bright tamarind drizzle.', 'price_minor' => 28000, 'food_type' => 'vegetarian'],
            ['name' => 'Sweets & Kulfi', 'dish' => 'Rose Pistachio Kulfi', 'description' => 'Rose cream, toasted pistachio and saffron.', 'price_minor' => 14500, 'food_type' => 'vegetarian'],
        ] as $position => $sample) {
            $sampleCategory = $restaurant->categories()->firstOrCreate(['name' => $sample['name']], [
                'description' => ['Charcoal skewers & chops', 'Comforting house curries', 'Bright, bold small plates', 'A little something sweet'][$position],
                'position' => $position + 1,
                'enabled' => true,
            ]);
            $restaurant->items()->firstOrCreate([
                'menu_category_id' => $sampleCategory->id,
                'name' => $sample['dish'],
            ], [
                'description' => $sample['description'],
                'price_minor' => $sample['price_minor'],
                'food_type' => $sample['food_type'],
                'available' => true,
                'featured' => true,
            ]);
        }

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
