<?php

namespace App\Domain\Restaurants;

use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Collection;

class RestaurantDesignSamples
{
    private const DEMO_IMAGE = 'images/demo/tableleaf-demo-food.png';

    /** @var list<array{name: string, description: string}> */
    private const CATEGORIES = [
        ['name' => 'Tandoor & Grill', 'description' => 'Charcoal skewers & chops'],
        ['name' => 'Signature Curries', 'description' => 'Comforting house curries'],
        ['name' => 'Street & Chaat', 'description' => 'Bright, bold small plates'],
        ['name' => 'Sweets & Kulfi', 'description' => 'A little something sweet'],
    ];

    /** @var list<array{category: string, name: string, description: string, price: int, food_type: string, image: string}> */
    private const DISHES = [
        ['category' => 'Lunch', 'name' => 'Roasted tomato toast', 'description' => 'Sourdough with slow-roasted tomato and fresh basil.', 'price' => 24000, 'food_type' => 'vegan', 'image' => 'dish-roasted-tomato-toast.jpg'],
        ['category' => 'Lunch', 'name' => 'Masala Paneer Wrap', 'description' => 'Toasted flatbread, spiced paneer, crunchy greens and coriander chutney.', 'price' => 26500, 'food_type' => 'vegetarian', 'image' => 'dish-paneer-wrap.jpg'],
        ['category' => 'Tandoor & Grill', 'name' => 'Tandoori Lamb Chops', 'description' => 'Ginger-garlic marinade over white-oak charcoal.', 'price' => 38500, 'food_type' => 'non_vegetarian', 'image' => 'dish-tandoori-lamb.jpg'],
        ['category' => 'Tandoor & Grill', 'name' => 'Smoky Paneer Tikka', 'description' => 'Clay-oven paneer with peppers, onion and mint chutney.', 'price' => 28500, 'food_type' => 'vegetarian', 'image' => 'dish-paneer-tikka.jpg'],
        ['category' => 'Signature Curries', 'name' => 'Smoked Dal Makhani', 'description' => 'Slow-smoked black lentils finished with cultured butter.', 'price' => 24500, 'food_type' => 'vegetarian', 'image' => 'dish-dal-makhani.jpg'],
        ['category' => 'Signature Curries', 'name' => 'Paneer Lababdar', 'description' => 'Soft paneer in a silky tomato gravy with fresh coriander.', 'price' => 26500, 'food_type' => 'vegetarian', 'image' => 'dish-paneer-lababdar.jpg'],
        ['category' => 'Street & Chaat', 'name' => 'Heirloom Burrata Chaat', 'description' => 'Creamy burrata, pomegranate and a bright tamarind drizzle.', 'price' => 28000, 'food_type' => 'vegetarian', 'image' => 'dish-burrata-chaat.jpg'],
        ['category' => 'Street & Chaat', 'name' => 'Crispy Papdi Aloo Chaat', 'description' => 'Golden papdi, spiced potato, cool yogurt and mint chutney.', 'price' => 19500, 'food_type' => 'vegetarian', 'image' => 'dish-papdi-chaat.jpg'],
        ['category' => 'Sweets & Kulfi', 'name' => 'Rose Pistachio Kulfi', 'description' => 'Rose cream, toasted pistachio and saffron.', 'price' => 14500, 'food_type' => 'vegetarian', 'image' => 'dish-rose-kulfi.jpg'],
        ['category' => 'Sweets & Kulfi', 'name' => 'Mango Saffron Shrikhand', 'description' => 'Silky mango yogurt with saffron and crushed pistachio.', 'price' => 13500, 'food_type' => 'vegetarian', 'image' => 'dish-mango-shrikhand.jpg'],
    ];

    /** @return Collection<int, MenuCategory> */
    public function categories(Restaurant $restaurant): Collection
    {
        $menu = $restaurant->defaultMenu;
        $categories = new Collection;

        foreach (self::CATEGORIES as $index => $sample) {
            $category = new MenuCategory;
            $category->forceFill([
                'id' => 990000 + $index,
                'restaurant_id' => $restaurant->id,
                'menu_id' => $menu?->id,
                'name' => $sample['name'],
                'description' => $sample['description'],
                'enabled' => true,
                'position' => $index,
                'available_items_count' => 2,
                'demo_image_url' => $this->categoryImageUrl($sample['name']),
            ]);
            $category->setRelation('menu', $menu);
            $items = collect(self::DISHES)
                ->filter(fn (array $dish): bool => $dish['category'] === $sample['name'])
                ->values()
                ->map(fn (array $dish, int $dishIndex): MenuItem => $this->dish($restaurant, $category, $dish, ($index * 2) + $dishIndex));
            $category->setRelation('placedItems', new Collection($items->all()));
            $categories->push($category);
        }

        return $categories;
    }

    /** @param Collection<int, MenuCategory> $categories
     *  @return Collection<int, MenuItem> */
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
        return array_map(fn (array $dish): string => asset('images/demo/'.$dish['image']), array_slice(self::DISHES, 0, 4));
    }

    public function categoryImageUrl(MenuCategory|string $category): string
    {
        $name = $category instanceof MenuCategory ? $category->name : $category;
        $dish = collect(self::DISHES)->firstWhere('category', $name);

        return asset('images/demo/'.($dish['image'] ?? self::DISHES[0]['image']));
    }

    public function dishImageUrl(MenuItem $dish): string
    {
        $sample = collect(self::DISHES)->firstWhere('name', $dish->name);

        return asset('images/demo/'.($sample['image'] ?? self::DISHES[0]['image']));
    }

    /** @param array{category: string, name: string, description: string, price: int, food_type: string, image: string} $sample */
    private function dish(Restaurant $restaurant, MenuCategory $category, array $sample, int $index): MenuItem
    {
        $dish = new MenuItem;
        $dish->forceFill([
            'id' => 991000 + $index,
            'restaurant_id' => $restaurant->id,
            'menu_category_id' => $category->id,
            'name' => $sample['name'],
            'description' => $sample['description'],
            'price_minor' => $sample['price'],
            'available' => true,
            'featured' => $index % 2 === 0,
            'food_type' => $sample['food_type'],
            'dietary_labels' => $sample['food_type'] === 'vegetarian' ? ['Kitchen favourite'] : [],
            'allergens' => [],
            'demo_image_url' => asset('images/demo/'.$sample['image']),
            'public_id' => null,
        ]);
        $dish->setRelation('variants', new Collection);

        return $dish;
    }
}
