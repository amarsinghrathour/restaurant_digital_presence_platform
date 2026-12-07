<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\RestaurantSiteImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RestaurantCatalogImageFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_images_are_created_replaced_removed_and_cleaned_when_archived(): void
    {
        Storage::fake('local');
        [$restaurant, $owner] = $this->tenant();
        $this->actingAs($owner);
        $category = $restaurant->categories()->create(['name' => 'Starters']);
        $payload = ['name' => 'Starters', 'position' => 0, 'enabled' => 1];

        $this->post(route('workspace.category', [$restaurant->slug, $category->id]), $payload + [
            'image' => UploadedFile::fake()->image('starters.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $firstImage = RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'category')->sole();
        Storage::disk('local')->assertExists($firstImage->path());
        $this->get(route('site.media.preview', [$restaurant->slug, $firstImage->key]))->assertOk();

        $this->post(route('workspace.category', [$restaurant->slug, $category->id]), $payload + [
            'image' => UploadedFile::fake()->image('starters-new.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $secondImage = RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'category')->sole();
        $this->assertNotSame($firstImage->key, $secondImage->key);
        Storage::disk('local')->assertMissing($firstImage->path());

        $this->post(route('workspace.category', [$restaurant->slug, $category->id]), $payload + ['remove_image' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('restaurant_site_images', ['id' => $secondImage->id]);
        Storage::disk('local')->assertMissing($secondImage->path());

        $this->post(route('workspace.category', [$restaurant->slug, $category->id]), $payload + [
            'image' => UploadedFile::fake()->image('starters-last.jpg'),
        ]);
        $archivedImage = RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'category')->sole();
        $this->delete(route('workspace.archive-category', [$restaurant->slug, $category->id]))->assertRedirect();
        $this->assertDatabaseMissing('restaurant_site_images', ['id' => $archivedImage->id]);
        Storage::disk('local')->assertMissing($archivedImage->path());
    }

    public function test_dish_images_are_managed_with_dish_updates_and_removed_on_archive(): void
    {
        Storage::fake('local');
        [$restaurant, $owner] = $this->tenant();
        $category = $restaurant->categories()->create(['name' => 'Mains']);
        $this->actingAs($owner);
        $payload = [
            'menu_category_id' => $category->id, 'name' => 'Roast carrots', 'price' => '12.50',
            'available' => 1, 'featured' => 1,
        ];

        $this->post(route('workspace.item', $restaurant->slug), $payload + [
            'site_image' => UploadedFile::fake()->image('carrots.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $dish = $restaurant->items()->sole();
        $firstImage = RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'dish')->sole();
        Storage::disk('local')->assertExists($firstImage->path());

        $this->post(route('workspace.item', [$restaurant->slug, $dish->id]), $payload + [
            'site_image' => UploadedFile::fake()->image('carrots-new.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $secondImage = RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'dish')->sole();
        $this->assertNotSame($firstImage->key, $secondImage->key);
        Storage::disk('local')->assertMissing($firstImage->path());

        $this->post(route('workspace.item', [$restaurant->slug, $dish->id]), $payload + ['remove_site_image' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('restaurant_site_images', ['id' => $secondImage->id]);
        Storage::disk('local')->assertMissing($secondImage->path());

        $this->post(route('workspace.item', [$restaurant->slug, $dish->id]), $payload + [
            'site_image' => UploadedFile::fake()->image('carrots-last.jpg'),
        ]);
        $archivedImage = RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'dish')->sole();
        $this->delete(route('workspace.archive', [$restaurant->slug, $dish->id]))->assertRedirect();
        $this->assertDatabaseMissing('restaurant_site_images', ['id' => $archivedImage->id]);
        Storage::disk('local')->assertMissing($archivedImage->path());
    }

    public function test_catalog_editor_accepts_dish_images_while_website_media_stays_brand_and_gallery_only(): void
    {
        Storage::fake('local');
        [$restaurant, $owner] = $this->tenant();
        $category = $restaurant->categories()->create(['name' => 'Mains']);
        $editor = User::factory()->create();
        $restaurant->users()->attach($editor, ['role' => 'menu_editor']);
        $this->actingAs($editor);

        $this->get(route('workspace.catalog.dishes', $restaurant->slug))->assertOk()
            ->assertSee('Dish image')->assertDontSee('Category image');
        $this->get(route('workspace.catalog.categories', $restaurant->slug))->assertOk()
            ->assertSee('Category image')->assertDontSee('Dish image');
        $this->get(route('site.media.index', $restaurant->slug))->assertForbidden();

        $this->actingAs($owner)->get(route('site.media.index', $restaurant->slug))
            ->assertOk()->assertDontSee('Dish photo')->assertDontSee('Category photo');
        $this->actingAs($editor)->get(route('site.media.index', $restaurant->slug))->assertForbidden();

        $this->post(route('workspace.item', $restaurant->slug), [
            'menu_category_id' => $category->id, 'name' => 'Soup', 'price' => '8.00', 'available' => 1,
            'site_image' => UploadedFile::fake()->image('soup.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('restaurant_site_images', ['restaurant_id' => $restaurant->id, 'kind' => 'dish']);
    }

    /** @return array{Restaurant, User} */
    private function tenant(): array
    {
        $owner = User::factory()->create();
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room']);
        $restaurant->users()->attach($owner, ['role' => 'owner']);

        return [$restaurant, $owner];
    }
}
