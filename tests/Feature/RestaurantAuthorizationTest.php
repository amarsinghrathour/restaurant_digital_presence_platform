<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RestaurantAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_membership_without_an_explicit_role_can_manage_the_workspace(): void
    {
        $restaurant = Restaurant::create(['name' => 'Legacy', 'slug' => 'legacy']);
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner);

        $this->assertSame(RestaurantRole::Owner, $owner->restaurantRole($restaurant));
        $this->actingAs($owner)->post('/app/manage/legacy/categories', [
            'name' => 'Main', 'position' => 1, 'enabled' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $restaurant->categories()->count());
    }

    public function test_manager_can_edit_existing_prices_and_publish_appearance(): void
    {
        [$restaurant, $item] = $this->openWorkspace(RestaurantRole::Manager);
        $this->post("/app/manage/{$restaurant->slug}/dishes/{$item->id}", $this->itemData($item) + [
            'price' => '18.05',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1805, $item->refresh()->price_minor);

        $this->post("/app/theme-studio/{$restaurant->slug}", [
            'preset' => 'garden', 'layout' => 'list', 'intent' => 'publish', 'revision' => 0,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($restaurant->refresh()->published_at);
    }

    public function test_menu_editor_can_edit_content_and_set_a_new_dish_initial_price(): void
    {
        [$restaurant, $item] = $this->openWorkspace(RestaurantRole::MenuEditor);
        $dishes = "/app/manage/{$restaurant->slug}/dishes";
        $this->get('/app')->assertOk()->assertSee('Manage your restaurant')->assertSee('Menus and dishes')->assertDontSee('Theme studio');
        $this->post("$dishes/{$item->id}", $this->itemData($item) + [
            'price' => '500.00',
        ])->assertSessionHasErrors('price');

        $data = array_replace($this->itemData($item), ['name' => 'New name']);
        $this->post("$dishes/{$item->id}", $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('New name', $item->refresh()->name);
        $this->assertSame(1000, $item->price_minor);

        $this->post($dishes, array_replace($data, ['name' => 'New dish', 'price' => '24.12']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2412, $restaurant->items()->where('name', 'New dish')->sole()->price_minor);
        $this->post("/app/theme-studio/{$restaurant->slug}")->assertForbidden();
        $this->delete("$dishes/{$item->id}")->assertRedirect();
        $this->assertSoftDeleted($item);
    }

    public function test_pricing_manager_can_write_only_price_on_an_existing_dish(): void
    {
        Storage::fake('local');
        [$restaurant, $item] = $this->openWorkspace(RestaurantRole::PricingManager);
        $dishes = "/app/manage/{$restaurant->slug}/dishes";

        $this->get('/app')->assertOk()->assertSee('Manage your restaurant')->assertSee('Pricing')->assertDontSee('Menus and dishes');
        $this->post($dishes)->assertForbidden();
        $this->post("/app/manage/{$restaurant->slug}/categories")->assertForbidden();
        $this->post("/app/theme-studio/{$restaurant->slug}")->assertForbidden();
        $this->delete("$dishes/{$item->id}")->assertForbidden();
        $this->post("$dishes/{$item->id}", [
            'price' => '19.99', 'price_minor' => '1', 'name' => 'Updated name',
            'image' => UploadedFile::fake()->image('test.jpg'), 'available' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame(1999, $item->price_minor);
        $this->assertSame('Toast', $item->name);
        $this->assertTrue($item->available);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_viewer_can_read_but_cannot_change_any_workspace_content(): void
    {
        [$restaurant, $item] = $this->openWorkspace(RestaurantRole::Viewer);
        $workspace = "/app/manage/{$restaurant->slug}";
        $this->get('/app')->assertOk()->assertSee('Overview')->assertSee('Green Room')->assertDontSee('Menus and dishes');
        $this->post("$workspace/categories")->assertForbidden();
        $this->post("$workspace/dishes")->assertForbidden();
        $this->post("$workspace/dishes/{$item->id}")->assertForbidden();
        $this->delete("$workspace/dishes/{$item->id}")->assertForbidden();
        $this->post("/app/theme-studio/{$restaurant->slug}")->assertForbidden();
        $this->get("$workspace/qr.svg")->assertOk();
    }

    public function test_a_users_capabilities_follow_each_membership_and_current_role(): void
    {
        [$first] = $this->openWorkspace(RestaurantRole::Manager);
        $manager = $first->users()->sole();
        $second = Restaurant::create(['name' => 'Second', 'slug' => 'second']);
        $second->users()->attach($manager, ['role' => RestaurantRole::Viewer->value]);

        $data = ['name' => 'Lunch', 'position' => 1, 'enabled' => 1];
        $this->post("/app/manage/{$first->slug}/categories", $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/app/manage/{$second->slug}/categories", $data)->assertForbidden();

        $first->users()->updateExistingPivot($manager->id, ['role' => RestaurantRole::Viewer->value]);
        $this->post("/app/manage/{$first->slug}/categories", $data)->assertForbidden();
    }

    /** @return array{Restaurant, MenuItem} */
    private function openWorkspace(RestaurantRole $role): array
    {
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room']);
        $category = $restaurant->categories()->create(['name' => 'Main']);
        $item = $restaurant->items()->create([
            'name' => 'Toast', 'menu_category_id' => $category->id, 'price_minor' => 1000,
        ]);
        $staff = User::factory()->create();
        $restaurant->users()->attach($staff, ['role' => $role->value]);
        $this->actingAs($staff);

        return [$restaurant, $item];
    }

    /** @return array{menu_category_id: int, name: string, available: int} */
    private function itemData(MenuItem $item): array
    {
        return ['menu_category_id' => $item->menu_category_id, 'name' => $item->name, 'available' => 1];
    }
}
