<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Restaurant;
use App\Models\RestaurantTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestOrderPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_order_submission_is_only_rendered_after_selecting_an_active_table(): void
    {
        [$restaurant, $table, $dish, $variant] = $this->orderingRestaurant();

        $this->get('/r/'.$restaurant->slug.'/menu')
            ->assertOk()
            ->assertSee('Which table are you at?')
            ->assertDontSee('data-guest-order-form', false)
            ->assertDontSee('Place order');

        $response = $this->get('/r/'.$restaurant->slug.'/menu?table_key='.$table->public_key)
            ->assertOk()
            ->assertSee('data-guest-order-form', false)
            ->assertSee('action="'.route('guest-orders.store', $restaurant->slug).'"', false)
            ->assertSee('name="table_key" value="'.$table->public_key.'"', false)
            ->assertSee('name="menu_id" value="'.$restaurant->defaultMenu->id.'"', false)
            ->assertSee('name="request_token" value="', false)
            ->assertSee('data-order-storage-key="tableleaf-order-'.$restaurant->slug.'-'.$table->public_key.'-'.$restaurant->defaultMenu->id.'"', false)
            ->assertSee('data-order-variant', false)
            ->assertSee('value="'.$variant->id.'"', false)
            ->assertSee('data-price-minor="'.$variant->price_minor.'"', false)
            ->assertSee('data-order-id="'.$dish->public_id.'"', false)
            ->assertSee('Place order')
            ->assertDontSee('Cancel order');
        $this->assertMatchesRegularExpression('/name="request_token" value="[A-Za-z0-9]{64}"/', $response->getContent());
    }

    public function test_waiter_reminder_stays_available_when_guest_ordering_is_disabled(): void
    {
        [$restaurant, $table] = $this->orderingRestaurant(enabled: false);

        $this->get('/r/'.$restaurant->slug.'/menu?table_key='.$table->public_key)
            ->assertOk()
            ->assertSee('Show to my waiter')
            ->assertDontSee('data-guest-order-form', false)
            ->assertDontSee('Place order');
    }

    /** @return array{Restaurant, RestaurantTable, MenuItem, MenuItemVariant} */
    private function orderingRestaurant(bool $enabled = true): array
    {
        $restaurant = Restaurant::create([
            'name' => 'Harbor',
            'slug' => 'harbor',
            'published_at' => now(),
        ]);
        $snapshot = $restaurant->planSnapshot();
        $snapshot['features']['table_management'] = true;
        $snapshot['features']['guest_ordering'] = true;
        $restaurant->forceFill([
            'restaurant_plan_snapshot' => $snapshot,
            'feature_preferences' => [
                'table_management' => $enabled,
                'guest_ordering' => $enabled,
            ],
        ])->save();
        $table = $restaurant->tables()->create(['name' => 'Patio 4']);
        $category = $restaurant->categories()->create(['name' => 'Plates']);
        $dish = $restaurant->items()->create([
            'menu_category_id' => $category->id,
            'name' => 'Grilled fish',
            'price_minor' => 2200,
        ]);
        $variant = MenuItemVariant::factory()->forItem($dish)->create([
            'name' => 'Large',
            'price_minor' => 2800,
        ]);

        return [$restaurant->fresh(), $table, $dish, $variant];
    }
}
