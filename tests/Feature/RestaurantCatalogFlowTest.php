<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RestaurantCatalogFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_reusable_dish_appears_in_two_menus_and_its_qr_still_follows_the_default(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room', 'published_at' => now()]);
        $restaurant->users()->attach($owner);
        $primary = $restaurant->categories()->create(['name' => 'Mains']);
        $this->actingAs($owner);

        $this->get(route('workspace.catalog.index', $restaurant->slug))->assertOk()->assertSee('Add a menu');
        $this->post(route('workspace.catalog.save', $restaurant->slug), [
            'name' => 'Lunch', 'slug' => 'lunch', 'position' => 1, 'enabled' => 1,
        ])->assertRedirectToRoute('workspace.catalog.index', $restaurant->slug)->assertSessionHasNoErrors();
        $lunch = $restaurant->menus()->where('slug', 'lunch')->firstOrFail();

        $this->post(route('workspace.category', $restaurant->slug), [
            'name' => 'Lunch dishes', 'description' => 'Lunch specials', 'menu_id' => $lunch->id,
            'position' => 0, 'enabled' => 1, 'return_to' => 'catalog',
        ])->assertRedirectToRoute('workspace.catalog.index', $restaurant->slug)->assertSessionHasNoErrors();
        $lunchCategory = $lunch->categories()->sole();

        $this->post(route('workspace.item', $restaurant->slug), [
            'name' => 'Tomato toast',
            'menu_category_id' => $primary->id,
            'price' => '240.05',
            'food_type' => 'vegan',
            'allergens' => 'Wheat, Soy, Wheat',
            'preparation_minutes' => 10,
            'available' => 1,
            'image' => UploadedFile::fake()->image('toast.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $item = $restaurant->items()->sole();
        $media = route('menu.media', [$restaurant->slug, basename($item->image)]);
        $this->assertSame(['Wheat', 'Soy'], $item->allergens);

        $this->post(route('workspace.catalog.place', [$restaurant->slug, $lunchCategory->id]), [
            'dish' => $item->id, 'position' => 1,
        ])->assertRedirectToRoute('workspace.catalog.categories', $restaurant->slug);
        $this->assertDatabaseCount('menu_items', 1);
        $this->get('/r/green-room/menu')->assertOk()->assertSee('Tomato toast')->assertSee('Wheat, Soy');
        $this->get('/r/green-room/menus/lunch')->assertOk()->assertSee('Lunch specials')->assertSee('Tomato toast');
        $this->get($media)->assertOk();

        $this->post(route('workspace.catalog.default', [$restaurant->slug, $lunch->id]))
            ->assertRedirectToRoute('workspace.catalog.index', $restaurant->slug);
        $this->get('/q/'.$restaurant->qr_key)->assertRedirect('/r/green-room/menu');
        $this->get('/r/green-room/menu')->assertOk()->assertSee('Lunch dishes');

        $this->delete(route('workspace.catalog.remove', [$restaurant->slug, $lunchCategory->id, $item->id]))
            ->assertRedirectToRoute('workspace.catalog.categories', $restaurant->slug);
        $this->get('/r/green-room/menu')->assertOk()->assertDontSee('Tomato toast');
        $this->get($media)->assertOk();

        $this->delete(route('workspace.archive-category', [$restaurant->slug, $primary->id]))->assertRedirect();
        $this->get($media)->assertNotFound();
        $this->assertDatabaseCount('menu_items', 1);
    }

    public function test_a_staff_member_cannot_place_another_restaurants_dish(): void
    {
        $manager = User::factory()->create();
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room']);
        $restaurant->users()->attach($manager, ['role' => 'manager']);
        $category = $restaurant->categories()->create(['name' => 'Mains']);
        $other = Restaurant::create(['name' => 'Other', 'slug' => 'other']);
        $otherCategory = $other->categories()->create(['name' => 'Other mains']);
        $dish = $other->items()->create([
            'menu_category_id' => $otherCategory->id, 'name' => 'Other dish', 'price_minor' => 100, 'available' => true,
        ]);

        $this->actingAs($manager)->post(route('workspace.catalog.place', [$restaurant->slug, $category->id]), [
            'dish' => $dish->id, 'position' => 1,
        ])->assertNotFound();

        $this->assertSame(0, $category->placedItems()->count());
    }
}
