<?php

namespace App\Domain\Restaurants;

use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Collection;

class RestaurantDesignSamples
{
    private const DEMO_IMAGE = 'images/demo/tableleaf-demo-food.png';

    private const CATEGORY_IMAGES = [
        self::DEMO_IMAGE,
        self::DEMO_IMAGE,
        self::DEMO_IMAGE,
        self::DEMO_IMAGE,
    ];

    private const DISHES = [
        ['Tandoori Lamb Chops', 'Ginger-garlic marinade over white-oak charcoal.', 38500, 'non_vegetarian', self::DEMO_IMAGE],
        ['Smoked Dal Makhani', 'Slow-smoked black lentils finished with cultured butter.', 24500, 'vegetarian', self::CATEGORY_IMAGES[1]],
        ['Heirloom Burrata Chaat', 'Creamy burrata, pomegranate and a bright tamarind drizzle.', 28000, 'vegetarian', self::CATEGORY_IMAGES[2]],
        ['Rose Pistachio Kulfi', 'Rose cream, toasted pistachio and saffron.', 14500, 'vegetarian', self::CATEGORY_IMAGES[3]],
    ];

    /** @return Collection<int, MenuCategory> */
    public function categories(Restaurant $restaurant): Collection
    {
        $menu = $restaurant->defaultMenu;
        $categories = new Collection;

        foreach (['Tandoor & Grill', 'Signature Curries', 'Street & Chaat', 'Sweets & Kulfi'] as $index => $name) {
            $category = new MenuCategory;
            $category->forceFill([
                'id' => 990000 + $index,
                'restaurant_id' => $restaurant->id,
                'menu_id' => $menu?->id,
                'name' => $name,
                'description' => ['Charcoal skewers & chops', 'Comforting house curries', 'Bright, bold small plates', 'A little something sweet'][$index],
                'enabled' => true,
                'position' => $index,
                'available_items_count' => 1,
                'demo_image_url' => asset(self::CATEGORY_IMAGES[$index]),
            ]);
            $category->setRelation('menu', $menu);
            $item = $this->dish($restaurant, $category, $index);
            $category->setRelation('placedItems', new Collection([$item]));
            $categories->push($category);
        }

        return $categories;
    }

    /** @return Collection<int, MenuItem> */
    public function featuredDishes(Restaurant $restaurant, Collection $categories): Collection
    {
        return $categories->map(fn (MenuCategory $category): MenuItem => $category->placedItems->first());
    }

    public function coverImageUrl(): string
    {
        return asset(self::DEMO_IMAGE);
    }

    /** @return list<string> */
    public function galleryImageUrls(): array
    {
        return array_fill(0, 4, asset(self::DEMO_IMAGE));
    }

    public function categoryImageUrl(MenuCategory $category): string
    {
        $index = match ($category->name) {
            'Tandoor & Grill', 'Lunch', 'Starters', 'Mains' => 0,
            'Signature Curries', 'Curries' => 1,
            'Street & Chaat', 'Street Food' => 2,
            'Sweets & Kulfi', 'Desserts' => 3,
            default => 0,
        };

        return asset(self::CATEGORY_IMAGES[$index]);
    }

    public function dishImageUrl(MenuItem $dish): string
    {
        $index = match (true) {
            str_contains(strtolower($dish->name), 'dal') || str_contains(strtolower($dish->name), 'curry') => 1,
            str_contains(strtolower($dish->name), 'chaat') => 2,
            str_contains(strtolower($dish->name), 'kulfi') || str_contains(strtolower($dish->name), 'sweet') => 3,
            default => 0,
        };

        return asset(self::DISHES[$index][4]);
    }

    private function dish(Restaurant $restaurant, MenuCategory $category, int $index): MenuItem
    {
        [$name, $description, $price, $foodType, $imageUrl] = self::DISHES[$index];
        $dish = new MenuItem;
        $dish->forceFill([
            'id' => 991000 + $index,
            'restaurant_id' => $restaurant->id,
            'menu_category_id' => $category->id,
            'name' => $name,
            'description' => $description,
            'price_minor' => $price,
            'available' => true,
            'featured' => true,
            'food_type' => $foodType,
            'dietary_labels' => $foodType === 'vegetarian' ? ['Kitchen favourite'] : [],
            'allergens' => [],
            'demo_image_url' => asset($imageUrl),
            'public_id' => null,
        ]);
        $dish->setRelation('variants', new Collection);

        return $dish;
    }
}
