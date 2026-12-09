<?php

namespace Tests\Feature;

use App\Domain\Plans\RestaurantPlanFeatures;
use App\Domain\Restaurants\ResolveRestaurantQrCode;
use App\Domain\Restaurants\RestaurantDesignSamples;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\RestaurantQrCode;
use App\Models\RestaurantTable;
use Database\Seeders\DemoRestaurantPremiumSeeder;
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

    public function test_demo_premium_seeder_grants_every_feature_and_links_its_qr_to_an_active_table(): void
    {
        $this->seed(DemoRestaurantPremiumSeeder::class);
        $this->seed(DemoRestaurantPremiumSeeder::class);

        $restaurant = Restaurant::query()->where('slug', 'tableleaf-demo')->firstOrFail();
        $expectedFeatures = array_fill_keys(array_keys(RestaurantPlanFeatures::definitions()), true);
        $plan = RestaurantPlan::query()->where('slug', 'tableleaf-demo-premium')->firstOrFail();
        $qrCode = RestaurantQrCode::query()->where('restaurant_id', $restaurant->id)
            ->where('name', 'Demo patio table')->firstOrFail();
        $table = RestaurantTable::query()->findOrFail($qrCode->table_id);

        $this->assertSame($expectedFeatures, RestaurantPlanFeatures::normalize($plan->features));
        $this->assertSame($plan->id, $restaurant->restaurant_plan_id);
        $this->assertSame($expectedFeatures, $restaurant->planSnapshot()['features']);
        $this->assertSame($expectedFeatures, RestaurantPlanFeatures::normalize($restaurant->feature_preferences));
        $this->assertTrue($restaurant->plan_expires_at->isFuture());
        $this->assertSame(1, RestaurantPlan::query()->where('slug', 'tableleaf-demo-premium')->count());
        $this->assertSame(1, RestaurantTable::query()->where('restaurant_id', $restaurant->id)->count());
        $this->assertSame(1, RestaurantQrCode::query()->where('restaurant_id', $restaurant->id)->count());

        foreach (array_keys($expectedFeatures) as $feature) {
            $this->assertTrue($restaurant->serviceFeatureEnabled($feature), $feature);
        }

        $this->assertTrue($table->active);
        $this->assertSame(
            '/r/tableleaf-demo/menu?table_key='.$table->public_key,
            app(ResolveRestaurantQrCode::class)->resolve($qrCode->key)['location'],
        );
    }
}
