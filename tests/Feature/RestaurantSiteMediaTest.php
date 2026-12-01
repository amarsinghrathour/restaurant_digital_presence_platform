<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\RestaurantSiteImage;
use App\Models\RestaurantSitePage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RestaurantSiteMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_upload_preview_publish_and_replace_a_normalized_logo(): void
    {
        Storage::fake('local');
        [$restaurant, $owner] = $this->restaurant('green-room');

        $this->actingAs($owner)->get(route('site.media.index', $restaurant->slug))
            ->assertOk()->assertSee('Website images');
        $this->upload($restaurant, 'logo', UploadedFile::fake()->image('large-logo.png', 1000, 500))
            ->assertRedirectToRoute('site.media.index', $restaurant->slug)->assertSessionHasNoErrors();

        $logo = RestaurantSiteImage::forRestaurant($restaurant)->sole();
        $this->assertSame(600, $logo->width);
        $this->assertSame(300, $logo->height);
        $this->assertSame('image/webp', getimagesizefromstring(Storage::disk('local')->get($logo->path()))['mime']);
        $this->assertSame('private', Storage::disk('local')->getVisibility($logo->path()));
        $this->get(route('site.media.preview', [$restaurant->slug, $logo->key]))
            ->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get($logo->publicUrl($restaurant))->assertNotFound();
        $this->patch(route('site.media.update', [$restaurant->slug, $logo->key]), [
            'alt' => 'Logo with a branch', 'position' => 2,
        ])->assertRedirectToRoute('site.media.index', $restaurant->slug);
        $this->assertSame('Logo with a branch', $logo->fresh()->alt);
        $this->assertSame(2, $logo->fresh()->position);

        $restaurant->update(['published_at' => now()]);
        $this->get($logo->publicUrl($restaurant))
            ->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->upload($restaurant, 'logo', UploadedFile::fake()->image('replacement.jpg'))
            ->assertRedirect()->assertSessionHasNoErrors();
        $newLogo = RestaurantSiteImage::forRestaurant($restaurant)->sole();
        $this->assertNotSame($logo->key, $newLogo->key);
        Storage::disk('local')->assertMissing($logo->path());
        $this->get($logo->publicUrl($restaurant))->assertNotFound();

        $this->delete(route('site.media.destroy', [$restaurant->slug, $newLogo->key]))
            ->assertRedirectToRoute('site.media.index', $restaurant->slug);
        $this->get($newLogo->publicUrl($restaurant))->assertNotFound();
        Storage::disk('local')->assertMissing($newLogo->path());
    }

    public function test_category_and_dish_photos_follow_visible_placements_and_draft_access(): void
    {
        Storage::fake('local');
        [$restaurant, $owner] = $this->restaurant('green-room', published: true);
        $category = $restaurant->categories()->create(['name' => 'Mains']);
        $dish = $restaurant->items()->create([
            'name' => 'Cauliflower', 'menu_category_id' => $category->id, 'price_minor' => 18000,
        ]);
        $this->actingAs($owner);

        $this->upload($restaurant, 'category', UploadedFile::fake()->image('category.jpg'), ['menu_category_id' => $category->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        foreach (['dish-a.jpg', 'dish-b.jpg'] as $file) {
            $this->upload($restaurant, 'dish', UploadedFile::fake()->image($file), ['menu_item_id' => $dish->id])
                ->assertRedirect()->assertSessionHasNoErrors();
        }

        $images = RestaurantSiteImage::forRestaurant($restaurant)->get();
        $this->assertCount(3, $images);
        foreach ($images as $image) {
            $this->get($image->publicUrl($restaurant))->assertOk();
        }

        $category->update(['enabled' => false]);
        foreach ($images as $image) {
            $this->get($image->publicUrl($restaurant))->assertNotFound();
        }

        $category->update(['enabled' => true]);
        $dish->delete();
        $this->get($images->firstWhere('kind', 'dish')->publicUrl($restaurant))->assertNotFound();
        $this->get($images->firstWhere('kind', 'category')->publicUrl($restaurant))->assertOk();
    }

    public function test_gallery_images_are_private_until_gallery_page_is_enabled(): void
    {
        Storage::fake('local');
        [$restaurant, $owner] = $this->restaurant('green-room', published: true);
        $this->actingAs($owner);

        $this->upload($restaurant, 'gallery', UploadedFile::fake()->image('dining-room.jpg'))
            ->assertRedirect()->assertSessionHasNoErrors();
        $image = RestaurantSiteImage::forRestaurant($restaurant)->sole();
        $this->get($image->publicUrl($restaurant))->assertNotFound();

        $page = RestaurantSitePage::forceCreate([
            'restaurant_id' => $restaurant->id, 'type' => 'gallery', 'title' => 'Gallery',
            'body' => '', 'enabled' => true, 'position' => 0,
        ]);
        $this->get($image->publicUrl($restaurant))->assertOk();
        $page->update(['enabled' => false]);
        $this->get($image->publicUrl($restaurant))->assertNotFound();
    }

    public function test_cross_tenant_targets_and_guests_cannot_access_private_images(): void
    {
        Storage::fake('local');
        [$restaurant, $owner] = $this->restaurant('green-room');
        [$other] = $this->restaurant('blue-room', published: true);
        $otherCategory = $other->categories()->create(['name' => 'Mains']);
        $image = RestaurantSiteImage::factory()->forRestaurant($other)->create();

        $this->get(route('site.media.preview', [$restaurant->slug, $image->key]))->assertRedirect();
        $this->actingAs($owner);
        $this->get(route('site.media.preview', [$restaurant->slug, $image->key]))->assertNotFound();
        $this->delete(route('site.media.destroy', [$restaurant->slug, $image->key]))->assertNotFound();
        $this->patch(route('site.media.update', [$restaurant->slug, $image->key]), ['alt' => 'New', 'position' => 0])
            ->assertNotFound();
        $this->get($image->publicUrl($restaurant))->assertNotFound();
        $this->get(route('site.media.index', $other->slug))->assertNotFound();
        $this->upload($restaurant, 'category', UploadedFile::fake()->image('dish.jpg'), ['menu_category_id' => $otherCategory->id])
            ->assertNotFound();

        $this->assertDatabaseCount('restaurant_site_images', 1);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_svg_and_editor_uploads_are_rejected(): void
    {
        Storage::fake('local');
        [$restaurant, $owner] = $this->restaurant('green-room');
        $this->actingAs($owner);

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" />');
        $this->upload($restaurant, 'logo', $svg)->assertSessionHasErrors('image');

        $editor = User::factory()->create();
        $restaurant->users()->attach($editor, ['role' => 'menu_editor']);
        $this->actingAs($editor);
        $this->get(route('site.media.index', $restaurant->slug))->assertForbidden();
        $this->upload($restaurant, 'logo', UploadedFile::fake()->image('logo.jpg'))->assertForbidden();
        $this->assertDatabaseCount('restaurant_site_images', 0);
    }

    private function upload(Restaurant $restaurant, string $kind, UploadedFile $file, array $extra = []): TestResponse
    {
        return $this->post(route('site.media.store', $restaurant->slug), $extra + [
            'kind' => $kind, 'image' => $file, 'position' => 0, 'alt' => 'Restaurant image',
        ]);
    }

    /** @return array{Restaurant, User} */
    private function restaurant(string $slug, bool $published = false): array
    {
        $owner = User::factory()->create();
        $restaurant = Restaurant::create([
            'name' => str_replace('-', ' ', ucfirst($slug)),
            'slug' => $slug,
            'published_at' => $published ? now() : null,
        ]);
        $restaurant->users()->attach($owner, ['role' => 'owner']);

        return [$restaurant, $owner];
    }
}
