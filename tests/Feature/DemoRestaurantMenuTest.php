<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantDesignSamples;
use App\Models\Restaurant;
use Database\Seeders\DemoRestaurantWebsiteSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoRestaurantMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_is_repeatable_and_menu_has_two_dishes_with_distinct_local_photos_per_category(): void
    {
        $this->seed(DemoRestaurantWebsiteSeeder::class);
        $this->seed(DemoRestaurantWebsiteSeeder::class);
        $restaurant = Restaurant::where('slug', 'tableleaf-demo')->firstOrFail();
        $categories = $restaurant->categories()->with('placedItems')->get();

        $this->assertCount(5, $categories);
        foreach ($categories as $category) {
            $this->assertCount(2, $category->placedItems, $category->name);
        }

        $response = $this->get('/r/tableleaf-demo/menu')->assertOk()
            ->assertSee('Masala Paneer Wrap')
            ->assertSee('Smoky Paneer Tikka')
            ->assertSee('Paneer Lababdar')
            ->assertSee('Crispy Papdi Aloo Chaat')
            ->assertSee('Mango Saffron Shrikhand');

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $photoSources = [];
        $imagesByDish = [];
        foreach ($xpath->query('//article[@data-dish]') as $article) {
            $name = trim($xpath->query('.//h3', $article)->item(0)?->textContent ?? 'unknown');
            $image = $xpath->query('.//img[@src]', $article)->item(0);
            $source = $image?->getAttribute('src') ?? '';
            $imagesByDish[$name] = basename((string) parse_url($source, PHP_URL_PATH));
            if ($source !== '') {
                $photoSources[] = $imagesByDish[$name];
            }
        }

        $this->assertCount(10, $photoSources, json_encode($imagesByDish, JSON_THROW_ON_ERROR));
        $this->assertCount(10, array_unique($photoSources));
        foreach ($photoSources as $photoSource) {
            $this->assertFileExists(public_path('images/demo/'.$photoSource));
        }
    }

    public function test_empty_theme_samples_have_two_different_dish_photos_in_each_category(): void
    {
        $restaurant = Restaurant::create(['name' => 'Preview', 'slug' => 'preview']);
        $categories = app(RestaurantDesignSamples::class)->categories($restaurant);

        $this->assertCount(4, $categories);
        foreach ($categories as $category) {
            $this->assertCount(2, $category->placedItems, $category->name);
            $this->assertNotSame(
                $category->placedItems[0]->demo_image_url,
                $category->placedItems[1]->demo_image_url,
                $category->name,
            );
        }
    }
}
