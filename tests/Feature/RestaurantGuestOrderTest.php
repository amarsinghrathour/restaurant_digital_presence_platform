<?php

namespace Tests\Feature;

use App\Models\AvailabilityWindow;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Restaurant;
use App\Models\RestaurantDomain;
use App\Models\RestaurantOrder;
use App\Models\RestaurantPlan;
use App\Models\RestaurantTable;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantGuestOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_order_uses_locked_prices_and_snapshots_while_hiding_the_raw_token(): void
    {
        [$restaurant, $menu, $table] = $this->restaurantWithOrdering();
        [$category, $dish] = $this->dish($restaurant, $menu, price: 2500, discount: 2200);
        $variant = MenuItemVariant::factory()->forItem($dish)->create([
            'name' => 'Large',
            'price_minor' => 3400,
            'discount_price_minor' => 3000,
        ]);
        $requestToken = Str::random(64);

        $this->post(route('guest-orders.store', $restaurant->slug), $this->input($menu, $table, $dish, $requestToken, [
            'variant_id' => $variant->id,
            'quantity' => 2,
        ]))->assertRedirect('/o/'.$requestToken)->assertSessionHasNoErrors();

        $order = RestaurantOrder::query()->with('lines')->sole();
        $line = $order->lines->sole();
        $this->assertSame($table->id, $order->restaurant_table_id);
        $this->assertSame($table->name, $order->table_name);
        $this->assertSame($restaurant->name, $order->restaurant_name);
        $this->assertSame($menu->name, $order->menu_name);
        $this->assertSame($restaurant->currency, $order->currency);
        $this->assertSame(6000, $order->subtotal_minor);
        $this->assertSame(6000, $order->total_minor);
        $this->assertSame('Grilled fish', $line->item_name);
        $this->assertSame($category->name, $line->category_name);
        $this->assertSame('Large', $line->variant_name);
        $this->assertSame(3000, $line->unit_price_minor);
        $this->assertSame(6000, $line->line_total_minor);
        $this->assertSame(hash('sha256', $requestToken), $order->request_token_hash);
        $this->assertDatabaseMissing('restaurant_orders', ['request_token_hash' => $requestToken]);

        $restaurant->update(['name' => 'New Harbor Name']);
        $dish->update(['name' => 'Renamed dish', 'price_minor' => 5000, 'discount_price_minor' => null]);
        $variant->update(['name' => 'Extra large', 'price_minor' => 6000, 'discount_price_minor' => null]);
        $this->get('/o/'.$requestToken)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('Order received')
            ->assertSee('Placed with Harbor-order')
            ->assertSee('Grilled fish')->assertSee('Large')->assertDontSee('Renamed dish')
            ->assertDontSee('New Harbor Name')
            ->assertSee('Your order is with the team');
        $this->get('/o/'.$requestToken.'/cancel')->assertNotFound();
    }

    public function test_repeating_the_same_request_token_returns_the_existing_order_without_duplicate_lines(): void
    {
        [$restaurant, $menu, $table] = $this->restaurantWithOrdering();
        [, $dish] = $this->dish($restaurant, $menu, price: 1250);
        $requestToken = Str::random(64);
        $payload = $this->input($menu, $table, $dish, $requestToken);

        $this->post(route('guest-orders.store', $restaurant->slug), $payload)->assertRedirect('/o/'.$requestToken);
        $originalOrder = RestaurantOrder::query()->sole();
        $dish->update(['name' => 'Updated after submit', 'price_minor' => 5000]);
        $this->post(route('guest-orders.store', $restaurant->slug), $payload)->assertRedirect('/o/'.$requestToken);

        $this->assertDatabaseCount('restaurant_orders', 1);
        $this->assertDatabaseCount('restaurant_order_lines', 1);
        $this->assertSame($originalOrder->id, RestaurantOrder::query()->sole()->id);
        $this->assertSame('Grilled fish', RestaurantOrder::query()->sole()->lines()->sole()->item_name);
        $this->assertSame(1250, RestaurantOrder::query()->sole()->total_minor);
    }

    public function test_foreign_tables_dishes_and_request_tokens_cannot_cross_restaurants(): void
    {
        [$restaurant, $menu, $table] = $this->restaurantWithOrdering();
        [$otherRestaurant, $otherMenu, $otherTable] = $this->restaurantWithOrdering('other');
        [, $dish] = $this->dish($restaurant, $menu);
        [, $foreignDish] = $this->dish($otherRestaurant, $otherMenu, slug: 'Other dish');
        $token = Str::random(64);

        $this->post(route('guest-orders.store', $restaurant->slug), $this->input($menu, $otherTable, $dish, $token))
            ->assertSessionHasErrors('table_key');
        $this->post(route('guest-orders.store', $restaurant->slug), $this->input($menu, $table, $foreignDish, $token))
            ->assertSessionHasErrors('items.0.public_id');
        $this->assertDatabaseCount('restaurant_orders', 0);

        $this->post(route('guest-orders.store', $restaurant->slug), $this->input($menu, $table, $dish, $token))
            ->assertRedirect('/o/'.$token);
        $this->post(route('guest-orders.store', $otherRestaurant->slug), $this->input($otherMenu, $otherTable, $foreignDish, $token))
            ->assertSessionHasErrors('request_token');
        $this->assertDatabaseCount('restaurant_orders', 1);
    }

    public function test_ordering_requires_the_plan_opt_in_and_a_valid_active_menu_table_and_dish(): void
    {
        [$restaurant, $menu, $table] = $this->restaurantWithOrdering(enabled: false);
        [, $dish] = $this->dish($restaurant, $menu);
        $payload = $this->input($menu, $table, $dish, Str::random(64));
        $this->post(route('guest-orders.store', $restaurant->slug), $payload)->assertNotFound();
        $this->assertDatabaseCount('restaurant_orders', 0);

        $restaurant->feature_preferences = ['table_management' => true, 'guest_ordering' => true];
        $restaurant->save();
        $dish->update(['available' => false]);
        $this->post(route('guest-orders.store', $restaurant->slug), $payload)->assertSessionHasErrors('items.0.public_id');
        $dish->update(['available' => true]);
        $menu->update(['enabled' => false]);
        $this->post(route('guest-orders.store', $restaurant->slug), $payload)->assertSessionHasErrors('menu_id');
        $menu->update(['enabled' => true]);
        $table->update(['active' => false]);
        $this->post(route('guest-orders.store', $restaurant->slug), $payload)->assertSessionHasErrors('table_key');
        $this->assertDatabaseCount('restaurant_orders', 0);
    }

    public function test_guest_cannot_submit_an_item_from_a_closed_category_or_a_foreign_variant(): void
    {
        [$restaurant, $menu, $table] = $this->restaurantWithOrdering();
        [$category, $dish] = $this->dish($restaurant, $menu);
        $variant = MenuItemVariant::factory()->forItem($dish)->create();
        $otherRestaurantDish = $restaurant->items()->create([
            'name' => 'Another dish', 'menu_category_id' => $category->id, 'price_minor' => 1500,
        ]);
        $requestToken = Str::random(64);

        $otherDishVariant = MenuItemVariant::factory()->forItem($otherRestaurantDish)->create();
        $this->post(route('guest-orders.store', $restaurant->slug), $this->input($menu, $table, $dish, $requestToken, [
            'variant_id' => $otherDishVariant->id,
        ]))->assertSessionHasErrors('items.0.variant_id');
        $this->post(route('guest-orders.store', $restaurant->slug), $this->input($menu, $table, $dish, $requestToken, [
            'variant_id' => null,
        ]))->assertSessionHasErrors('items.0.variant_id');

        AvailabilityWindow::create([
            'restaurant_id' => $restaurant->id,
            'menu_category_id' => $category->id,
            'iso_weekday' => 1,
            'starts_at_minute' => 10 * 60,
            'ends_at_minute' => 11 * 60,
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-11-30 12:30:00', 'Asia/Kolkata'));
        $this->post(route('guest-orders.store', $restaurant->slug), $this->input($menu, $table, $dish, $requestToken, [
            'variant_id' => $variant->id,
        ]))->assertSessionHasErrors('items.0.public_id');
        $this->assertDatabaseCount('restaurant_orders', 0);
    }

    public function test_custom_domain_can_submit_and_view_only_its_own_tokenized_order(): void
    {
        [$restaurant, $menu, $table] = $this->restaurantWithOrdering();
        [$otherRestaurant, $otherMenu, $otherTable] = $this->restaurantWithOrdering('other');
        [, $dish] = $this->dish($restaurant, $menu);
        [, $foreignDish] = $this->dish($otherRestaurant, $otherMenu);
        RestaurantDomain::factory()->for($restaurant)->create([
            'domain' => 'menu.orders.example',
            'verified_at' => now(),
            'tls_verified_at' => now(),
        ]);
        $requestToken = Str::random(64);
        $payload = $this->input($menu, $table, $dish, $requestToken);
        $this->withServerVariables(['HTTPS' => 'on', 'SERVER_PORT' => '443']);

        $this->post('https://menu.orders.example/orders', $payload)->assertRedirect('/order/'.$requestToken);
        $this->get('https://menu.orders.example/order/'.$requestToken)->assertOk()->assertSee('Grilled fish');

        $foreignToken = Str::random(64);
        $this->post('http://localhost:8000/r/'.$otherRestaurant->slug.'/orders', $this->input($otherMenu, $otherTable, $foreignDish, $foreignToken))
            ->assertRedirect('/o/'.$foreignToken);
        $this->get('https://menu.orders.example/order/'.$foreignToken)->assertNotFound();
    }

    /** @return array{Restaurant, Menu, RestaurantTable} */
    private function restaurantWithOrdering(string $slug = 'harbor-order', bool $enabled = true): array
    {
        $plan = RestaurantPlan::factory()->create(['features' => [
            'table_management' => true,
            'guest_ordering' => true,
        ]]);
        $restaurant = Restaurant::create(['name' => ucfirst($slug), 'slug' => $slug, 'published_at' => now()]);
        $restaurant->plan()->associate($plan);
        $restaurant->restaurant_plan_snapshot = $plan->assignmentSnapshot();
        $restaurant->feature_preferences = $enabled
            ? ['table_management' => true, 'guest_ordering' => true]
            : ['table_management' => false, 'guest_ordering' => false];
        $restaurant->save();
        $menu = $restaurant->defaultMenu;
        $table = $restaurant->tables()->create(['name' => 'Patio 4']);

        return [$restaurant->fresh(), $menu, $table];
    }

    /** @return array{MenuCategory, MenuItem} */
    private function dish(Restaurant $restaurant, Menu $menu, int $price = 2000, ?int $discount = null, ?string $slug = null): array
    {
        $category = $menu->categories()->create(['name' => 'Main courses']);
        $dish = $restaurant->items()->create([
            'name' => $slug ?? 'Grilled fish',
            'menu_category_id' => $category->id,
            'price_minor' => $price,
            'discount_price_minor' => $discount,
            'available' => true,
        ]);

        return [$category, $dish];
    }

    /** @return array<string, mixed> */
    private function input(Menu $menu, RestaurantTable $table, MenuItem $dish, string $requestToken, array $overrides = []): array
    {
        return [
            'menu_id' => $menu->id,
            'table_key' => $table->public_key,
            'request_token' => $requestToken,
            'items' => [array_merge([
                'public_id' => $dish->public_id,
                'quantity' => 1,
            ], $overrides)],
        ];
    }
}
