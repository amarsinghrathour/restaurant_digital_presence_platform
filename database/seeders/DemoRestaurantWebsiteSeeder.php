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
        $restaurant->items()->firstOrCreate([
            'menu_category_id' => $category->id,
            'name' => 'Masala Paneer Wrap',
        ], [
            'description' => 'Toasted flatbread, spiced paneer, crunchy greens and coriander chutney.',
            'price_minor' => 26500,
            'food_type' => 'vegetarian',
            'dietary_labels' => ['Kitchen favourite'],
            'available' => true,
            'featured' => true,
        ]);

        foreach ([
            ['name' => 'Tandoor & Grill', 'dish' => 'Tandoori Lamb Chops', 'description' => 'Ginger-garlic marinade over white-oak charcoal.', 'price_minor' => 38500, 'food_type' => 'non_vegetarian', 'second_dish' => 'Smoky Paneer Tikka', 'second_description' => 'Clay-oven paneer with peppers, onion and mint chutney.', 'second_price' => 28500],
            ['name' => 'Signature Curries', 'dish' => 'Smoked Dal Makhani', 'description' => 'Slow-smoked black lentils finished with cultured butter.', 'price_minor' => 24500, 'food_type' => 'vegetarian', 'second_dish' => 'Paneer Lababdar', 'second_description' => 'Soft paneer in a silky tomato gravy with fresh coriander.', 'second_price' => 26500],
            ['name' => 'Street & Chaat', 'dish' => 'Heirloom Burrata Chaat', 'description' => 'Creamy burrata, pomegranate and a bright tamarind drizzle.', 'price_minor' => 28000, 'food_type' => 'vegetarian', 'second_dish' => 'Crispy Papdi Aloo Chaat', 'second_description' => 'Golden papdi, spiced potato, cool yogurt and mint chutney.', 'second_price' => 19500],
            ['name' => 'Sweets & Kulfi', 'dish' => 'Rose Pistachio Kulfi', 'description' => 'Rose cream, toasted pistachio and saffron.', 'price_minor' => 14500, 'food_type' => 'vegetarian', 'second_dish' => 'Mango Saffron Shrikhand', 'second_description' => 'Silky mango yogurt with saffron and crushed pistachio.', 'second_price' => 13500],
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
            $restaurant->items()->firstOrCreate([
                'menu_category_id' => $sampleCategory->id,
                'name' => $sample['second_dish'],
            ], [
                'description' => $sample['second_description'],
                'price_minor' => $sample['second_price'],
                'food_type' => 'vegetarian',
                'dietary_labels' => ['Kitchen favourite'],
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
