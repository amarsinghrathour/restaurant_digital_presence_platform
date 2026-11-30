<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestaurantPricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_base_and_variant_prices_have_independent_history_and_discounts(): void
    {
        [$restaurant, $owner, $item] = $this->restaurantWithDish('first');
        $this->actingAs($owner, 'web');
        $this->get(route('workspace.pricing.index', $restaurant->slug))->assertOk()->assertSee('Bulk price change');

        $this->post(route('workspace.pricing.variants.create', $restaurant->slug), [
            'item' => $item->getKey(), 'name' => 'Small', 'price' => '9.99', 'discount_price' => '7.99',
        ])->assertRedirectToRoute('workspace.pricing.index', $restaurant->slug)->assertSessionHasNoErrors();

        $variant = MenuItemVariant::where('menu_item_id', $item->getKey())->sole();
        $this->assertSame(999, $variant->price_minor);
        $this->assertSame(799, $variant->discount_price_minor);
        $this->assertSame(2000, $item->fresh()->price_minor);

        $this->post(route('workspace.pricing.update', $restaurant->slug), [
            'target' => (string) $item->getKey(), 'price' => '25.50', 'discount_price' => '22.50',
        ])->assertRedirectToRoute('workspace.pricing.index', $restaurant->slug)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('menu_price_changes', [
            'restaurant_id' => $restaurant->getKey(),
            'menu_item_id' => $item->getKey(),
            'menu_item_variant_id' => null,
            'changed_by' => $owner->getKey(),
            'previous_price_minor' => 2000,
            'price_minor' => 2550,
            'discount_price_minor' => 2250,
            'source' => 'manual',
        ]);
        $this->assertDatabaseHas('menu_price_changes', [
            'menu_item_variant_id' => $variant->getKey(), 'price_minor' => 999, 'source' => 'created',
        ]);

        $this->post(route('workspace.pricing.update', $restaurant->slug), [
            'target' => $item->getKey().':'.$variant->getKey(), 'price' => '10.00', 'discount_price' => '10.00',
        ])->assertSessionHasErrors('discount_price');
        $this->assertSame(999, $variant->fresh()->price_minor);
        $this->assertDatabaseCount('menu_price_changes', 2);
        $this->get(route('workspace.pricing.index', $restaurant->slug))->assertOk()->assertSee('Small')->assertSee('25.50');
    }

    public function test_bulk_updates_apply_signed_amounts_and_round_percentages_once(): void
    {
        [$restaurant, $actor, $item] = $this->restaurantWithDish('first', RestaurantRole::PricingManager);
        $variant = MenuItemVariant::factory()->forItem($item)->create(['price_minor' => 999, 'discount_price_minor' => 199]);
        $this->actingAs($actor, 'web');

        $targets = [(string) $item->getKey(), $item->getKey().':'.$variant->getKey()];
        $bulkRoute = route('workspace.pricing.bulk', $restaurant->slug);
        $this->post($bulkRoute, ['targets' => $targets, 'mode' => 'fixed', 'adjustment' => '0.01'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post($bulkRoute, ['targets' => $targets, 'mode' => 'percent', 'adjustment' => '-50'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1001, $item->fresh()->price_minor);
        $this->assertSame(500, $variant->fresh()->price_minor);
        $this->assertSame(100, $variant->fresh()->discount_price_minor);
        $this->assertSame(4, DB::table('menu_price_changes')->where('source', 'bulk')->count());
    }

    public function test_bulk_pricing_rejects_mixed_tenant_pairs_and_rolls_back_prior_changes(): void
    {
        [$restaurant, $owner, $item] = $this->restaurantWithDish('first');
        [, , $other] = $this->restaurantWithDish('second');
        $foreignVariant = MenuItemVariant::factory()->forItem($other)->create();
        $this->actingAs($owner, 'web');
        $bulkRoute = route('workspace.pricing.bulk', $restaurant->slug);

        foreach ([(string) $other->getKey(), $item->getKey().':'.$foreignVariant->getKey()] as $foreignTarget) {
            $this->post($bulkRoute, [
                'targets' => [(string) $item->getKey(), $foreignTarget], 'mode' => 'fixed', 'adjustment' => '1',
            ])->assertNotFound();
            $this->assertSame(2000, $item->fresh()->price_minor);
            $this->assertDatabaseCount('menu_price_changes', 0);
        }

        $this->post($bulkRoute, [
            'targets' => [(string) $item->getKey()], 'mode' => 'fixed', 'adjustment' => '-20.01',
        ])->assertSessionHasErrors('price');
        $this->assertSame(2000, $item->fresh()->price_minor);
    }

    public function test_schedule_activation_runs_in_effective_order_and_is_idempotent(): void
    {
        $this->travelTo(now()->startOfMinute());
        [$restaurant, $owner, $item] = $this->restaurantWithDish('first');
        $variant = MenuItemVariant::factory()->forItem($item)->create(['price_minor' => 800]);
        $this->actingAs($owner, 'web');
        $route = route('workspace.pricing.schedule', $restaurant->slug);

        foreach ([
            [(string) $item->getKey(), '24', 20],
            [(string) $item->getKey(), '22', 10],
            [$item->getKey().':'.$variant->getKey(), '10', 10],
        ] as [$target, $price, $minutes]) {
            $this->post($route, [
                'target' => $target,
                'price' => $price,
                'effective_at' => now()->utc()->addMinutes($minutes)->format('Y-m-d\TH:i'),
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->artisan('pricing:activate-scheduled')->expectsOutput('Activated 0 scheduled prices.')->assertSuccessful();
        $this->assertSame(2000, $item->fresh()->price_minor);

        $this->travel(25)->minutes();
        $this->artisan('pricing:activate-scheduled')->expectsOutput('Activated 3 scheduled prices.')->assertSuccessful();
        $this->artisan('pricing:activate-scheduled')->expectsOutput('Activated 0 scheduled prices.')->assertSuccessful();

        $this->assertSame(2400, $item->fresh()->price_minor);
        $this->assertSame(1000, $variant->fresh()->price_minor);
        $this->assertDatabaseCount('menu_price_changes', 3);
        $this->assertDatabaseHas('menu_price_changes', [
            'menu_item_id' => $item->getKey(),
            'menu_item_variant_id' => null,
            'previous_price_minor' => 2200,
            'price_minor' => 2400,
            'source' => 'scheduled',
        ]);
        $this->assertSame(3, DB::table('menu_scheduled_prices')->where('status', 'activated')->count());
    }

    public function test_archived_variants_keep_history_and_scheduled_prices_are_skipped(): void
    {
        $this->travelTo(now()->startOfMinute());
        [$restaurant, $owner, $item] = $this->restaurantWithDish('first');
        $this->actingAs($owner, 'web');
        $this->post(route('workspace.pricing.variants.create', $restaurant->slug), [
            'item' => $item->getKey(), 'name' => 'Small', 'price' => '8',
        ])->assertRedirect();
        $variant = MenuItemVariant::sole();
        $key = $item->getKey().':'.$variant->getKey();
        $this->post(route('workspace.pricing.schedule', $restaurant->slug), [
            'target' => $key, 'price' => '10', 'effective_at' => now()->utc()->addMinutes(5)->format('Y-m-d\TH:i'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->delete(route('workspace.pricing.variants.archive', $restaurant->slug), ['target' => $key])->assertRedirect();

        $this->travel(6)->minutes();
        $this->artisan('pricing:activate-scheduled')->expectsOutput('Activated 0 scheduled prices.')->assertSuccessful();
        $this->assertSoftDeleted($variant);
        $this->assertDatabaseHas('menu_scheduled_prices', ['menu_item_variant_id' => $variant->getKey(), 'status' => 'skipped']);
        $this->assertDatabaseCount('menu_price_changes', 1);
    }

    public function test_schedules_can_be_cancelled_only_by_their_restaurant_before_activation(): void
    {
        $this->travelTo(now()->startOfMinute());
        [$restaurant, $owner, $item] = $this->restaurantWithDish('first');
        [$otherRestaurant, $otherOwner] = $this->restaurantWithDish('second');
        $this->actingAs($owner, 'web');
        $this->post(route('workspace.pricing.schedule', $restaurant->slug), [
            'target' => (string) $item->getKey(),
            'price' => '10',
            'effective_at' => now()->utc()->addMinutes(5)->format('Y-m-d\TH:i'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $scheduleId = DB::table('menu_scheduled_prices')->value('id');

        $this->actingAs($otherOwner, 'web')->delete(route('workspace.pricing.schedule.cancel', [$otherRestaurant->slug, $scheduleId]))
            ->assertNotFound();
        $url = route('workspace.pricing.schedule.cancel', [$restaurant->slug, $scheduleId]);
        $this->actingAs($owner, 'web')->delete($url)->assertRedirectToRoute('workspace.pricing.index', $restaurant->slug);
        $this->delete($url)->assertNotFound();

        $this->travel(6)->minutes();
        $this->artisan('pricing:activate-scheduled')->expectsOutput('Activated 0 scheduled prices.')->assertSuccessful();
        $this->assertSame(2000, $item->fresh()->price_minor);
        $this->assertDatabaseHas('menu_scheduled_prices', ['id' => $scheduleId, 'status' => 'cancelled']);
        $this->assertDatabaseCount('menu_price_changes', 0);
    }

    public function test_menu_editors_cannot_open_or_mutate_prices_and_tenants_cannot_read_each_other(): void
    {
        [$restaurant, $editor, $item] = $this->restaurantWithDish('first', RestaurantRole::MenuEditor);
        [$foreign] = $this->restaurantWithDish('second');
        $this->actingAs($editor, 'web');

        $this->get(route('workspace.pricing.index', $foreign->slug))->assertNotFound();
        $this->get(route('workspace.pricing.index', $restaurant->slug))->assertForbidden();
        $this->post(route('workspace.pricing.update', $restaurant->slug), [
            'target' => (string) $item->getKey(), 'price' => '1',
        ])->assertForbidden();
        $this->assertDatabaseCount('menu_price_changes', 0);
    }

    /** @return array{Restaurant, User, MenuItem} */
    private function restaurantWithDish(string $slug, RestaurantRole $role = RestaurantRole::Owner): array
    {
        $restaurant = Restaurant::create(['name' => ucfirst($slug), 'slug' => $slug]);
        $actor = User::factory()->create();
        $restaurant->users()->attach($actor, ['role' => $role->value]);
        $category = $restaurant->categories()->create(['name' => 'Dinner']);
        $item = $restaurant->items()->create([
            'menu_category_id' => $category->getKey(), 'name' => 'Menu Item', 'price_minor' => 2000,
        ]);

        return [$restaurant, $actor, $item];
    }
}
