<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicDishTest extends TestCase
{
    use RefreshDatabase;

    public function test_html_filters_and_dish_details_work_without_javascript(): void
    {
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room', 'published_at' => now()]);
        $category = $restaurant->categories()->create(['name' => 'Dishes']);
        $vegan = $restaurant->items()->create([
            'menu_category_id' => $category->id, 'name' => 'Tofu toast', 'price_minor' => 24005,
            'food_type' => 'vegan', 'allergens' => ['Soy'], 'dietary_labels' => ['Spicy'],
        ]);
        $restaurant->items()->create([
            'menu_category_id' => $category->id, 'name' => 'Roast chicken', 'price_minor' => 40000,
            'food_type' => 'non_vegetarian',
        ]);
        $dishUrl = route('menu.dish', [$restaurant->slug, $vegan->public_id]);

        $this->get('/r/green-room/menu?food=vegetarian&q=SPICY')->assertOk()
            ->assertSee('Tofu toast')->assertDontSee('Roast chicken')->assertSee($dishUrl);
        $this->get('/r/green-room/menu?q=unmatched')->assertOk()->assertSee('No dishes match your filters.');
        $this->get($dishUrl)->assertOk()->assertSee('Tofu toast')->assertSee('₹240.05')->assertSee('Soy');

        $vegan->update(['name' => 'Crispy tofu']);
        $this->get($dishUrl)->assertOk()->assertSee('Crispy tofu');
    }

    public function test_dish_detail_requires_a_visible_placement_in_the_requested_restaurant(): void
    {
        $one = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room', 'published_at' => now()]);
        $two = Restaurant::create(['name' => 'Other', 'slug' => 'other', 'published_at' => now()]);
        $category = $one->categories()->create(['name' => 'Dishes']);
        $dish = $one->items()->create([
            'menu_category_id' => $category->id, 'name' => 'Toast', 'price_minor' => 200,
        ]);
        $url = route('menu.dish', [$one->slug, $dish->public_id]);

        $this->get(route('menu.dish', [$two->slug, $dish->public_id]))->assertNotFound();
        $category->update(['enabled' => false]);
        $this->get($url)->assertNotFound();
        $category->update(['enabled' => true]);
        $dish->delete();
        $this->get($url)->assertNotFound();
    }
}
