<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantWorkspaceNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_sidebar_links_use_the_selected_restaurant_and_show_available_tools(): void
    {
        $user = User::factory()->create();
        $restaurant = Restaurant::create(['name' => 'Selected Café', 'slug' => 'selected-cafe']);
        $otherRestaurant = Restaurant::create(['name' => 'Other Café', 'slug' => 'other-cafe']);
        $restaurant->users()->attach($user, ['role' => RestaurantRole::Owner->value]);
        $otherRestaurant->users()->attach($user, ['role' => RestaurantRole::Owner->value]);

        $response = $this->actingAs($user, 'web')->get('/app?restaurant=selected-cafe')->assertOk();

        $response->assertSee(route('workspace.catalog.index', $restaurant->slug), false)
            ->assertSee(route('workspace.pricing.index', $restaurant->slug), false)
            ->assertSee(route('website.index', $restaurant->slug), false)
            ->assertSee(route('site.media.index', $restaurant->slug), false)
            ->assertSee(route('staff.index', $restaurant->slug), false)
            ->assertSee(route('filament.restaurant.pages.workspace', ['restaurant' => $restaurant->slug]), false)
            ->assertSee('workspace-dashboard-shell', false)
            ->assertSee('data-workspace-sidebar-toggle', false)
            ->assertSee('workspace-stat-grid', false)
            ->assertSee('css/workspace.css')
            ->assertDontSee('Category name')
            ->assertDontSee('Dish name')
            ->assertSee('Selected Café')
            ->assertSee('Other Café');

        $this->assertSame(1, substr_count($response->getContent(), 'data-workspace-sidebar-toggle'));
    }

    public function test_sidebar_only_shows_features_allowed_by_each_restaurant_role(): void
    {
        $menuEditor = User::factory()->create();
        $menuRestaurant = Restaurant::create(['name' => 'Menu Café', 'slug' => 'menu-cafe']);
        $menuRestaurant->users()->attach($menuEditor, ['role' => RestaurantRole::MenuEditor->value]);

        $this->actingAs($menuEditor, 'web')->get('/app?restaurant=menu-cafe')->assertOk()
            ->assertSee(route('workspace.catalog.index', $menuRestaurant->slug), false)
            ->assertSee('Menus and dishes')
            ->assertDontSee('Pricing')
            ->assertDontSee('Website content')
            ->assertDontSee('Staff');

        $viewer = User::factory()->create();
        $viewerRestaurant = Restaurant::create(['name' => 'Viewer Café', 'slug' => 'viewer-cafe']);
        $viewerRestaurant->users()->attach($viewer, ['role' => RestaurantRole::Viewer->value]);

        $this->actingAs($viewer, 'web')->get('/app?restaurant=viewer-cafe')->assertOk()
            ->assertDontSee('Menus and dishes')
            ->assertDontSee('Availability')
            ->assertDontSee('Pricing')
            ->assertDontSee('Website content')
            ->assertDontSee('QR analytics')
            ->assertDontSee('Staff');
    }

    public function test_nested_availability_page_has_a_route_aware_back_link(): void
    {
        $user = User::factory()->create();
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room']);
        $restaurant->users()->attach($user, ['role' => RestaurantRole::Owner->value]);
        $menu = $restaurant->menus()->firstOrFail();

        $this->actingAs($user, 'web')->get(route('availability.show', [$restaurant->slug, 'menu', $menu->id]))
            ->assertOk()
            ->assertSee('Back to availability')
            ->assertSee(route('availability.index', $restaurant->slug), false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_menu_and_pricing_indexes_link_back_to_the_workspace_overview(): void
    {
        $user = User::factory()->create();
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room']);
        $restaurant->users()->attach($user, ['role' => RestaurantRole::Owner->value]);

        foreach ([
            route('workspace.catalog.index', $restaurant->slug),
            route('workspace.pricing.index', $restaurant->slug),
        ] as $url) {
            $this->actingAs($user, 'web')->get($url)->assertOk()
                ->assertSee('Back to overview')
                ->assertSee(route('filament.restaurant.pages.workspace', ['restaurant' => $restaurant->slug]), false)
                ->assertDontSee('Back to menus')
                ->assertDontSee('Back to pricing');
        }
    }
}
