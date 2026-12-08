<?php

namespace Tests\Feature;

use App\Domain\Restaurants\ResolveRestaurantQrCode;
use App\Domain\Restaurants\RestaurantQrDestination;
use App\Domain\Restaurants\RestaurantRole;
use App\Models\AvailabilityWindow;
use App\Models\Menu;
use App\Models\Restaurant;
use App\Models\RestaurantQrCode;
use App\Models\RestaurantSiteImage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantQrCodeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_edit_deactivate_restore_and_regenerate_a_code(): void
    {
        $restaurant = $this->restaurant();
        $this->enableTableManagement($restaurant);
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);
        $menu = Menu::factory()->for($restaurant)->create();
        $table = $restaurant->tables()->create(['name' => 'Patio & 4']);
        $otherTable = $restaurant->tables()->create(['name' => 'Dining room']);
        $resolver = app(ResolveRestaurantQrCode::class);
        $index = route('workspace.qr-codes.index', $restaurant->slug);

        $this->actingAs($owner, 'web');
        $this->get($index)->assertOk()->assertSee('Original menu code')->assertSee('Create QR code');
        $this->get(route('workspace.qr-codes.create', $restaurant->slug))
            ->assertOk()->assertSee('Code name')->assertSee('Destination');
        $this->post(route('workspace.qr-codes.store', $restaurant->slug), $this->input([
            'destination' => 'table', 'table_id' => $table->id,
        ]))->assertRedirect($index)->assertSessionHasNoErrors();
        $code = RestaurantQrCode::sole();
        $firstKey = $code->key;

        $this->assertTrue(Str::isUlid($firstKey));
        $this->assertSame(RestaurantQrDestination::Table, $code->destination);
        $tableLocation = '/r/garden/menu?table_key='.$table->public_key;
        $this->assertSame($tableLocation, $resolver->resolve($firstKey)['location']);
        $this->get(route('menu.qr', $firstKey))->assertRedirect($tableLocation)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get($index)->assertOk()->assertSee('Entrance card')->assertSee('Patio &amp; 4', false);
        $edit = route('workspace.qr-codes.edit', [$restaurant->slug, $code->id]);
        $this->get($edit)->assertOk()->assertSee('Regenerating expires the previous link');

        $this->put(route('workspace.qr-codes.update', [$restaurant->slug, $code->id]), $this->input([
            'destination' => 'table', 'table_id' => $otherTable->id, 'menu_id' => $menu->id,
            'name' => 'Updated label', 'foreground' => '#424242',
        ]))->assertRedirect($index)->assertSessionHasNoErrors();
        $this->assertSame($firstKey, $code->refresh()->key);
        $this->assertSame('/r/garden/menus/'.$menu->slug.'?table_key='.$otherTable->public_key, $resolver->resolve($firstKey)['location']);

        $active = route('workspace.qr-codes.active', [$restaurant->slug, $code->id]);
        $this->patch($active, ['active' => 0])->assertRedirect($index);
        $this->assertNull($resolver->resolve($firstKey));
        $this->patch($active, ['active' => 1])->assertRedirect($index);
        $this->assertSame($firstKey, $resolver->resolve($firstKey)['code']->key);

        $this->post(route('workspace.qr-codes.regenerate', [$restaurant->slug, $code->id]))->assertRedirect($index);
        $this->assertNotSame($firstKey, $code->refresh()->key);
        $this->assertNull($resolver->resolve($firstKey));
        $this->assertSame($code->id, $resolver->resolve($code->key)['code']->id);
        $this->assertDatabaseHas('restaurant_audit_entries', [
            'restaurant_id' => $restaurant->id, 'actor_id' => $owner->id, 'action' => 'qr.regenerated',
        ]);
    }

    public function test_manager_cannot_assign_another_tenants_menu_or_category_or_modify_their_code(): void
    {
        $restaurant = $this->restaurant();
        $other = $this->restaurant('other');
        $manager = User::factory()->create();
        $viewer = User::factory()->create();
        $restaurant->users()->attach($manager, ['role' => RestaurantRole::Manager->value]);
        $restaurant->users()->attach($viewer, ['role' => RestaurantRole::Viewer->value]);
        $foreignMenu = $other->defaultMenu;
        $foreignCategory = $foreignMenu->categories()->create(['name' => 'Side dishes']);
        $foreignCode = RestaurantQrCode::factory()->for($other)->create();

        $this->actingAs($viewer, 'web')->get(route('workspace.qr-codes.create', $restaurant->slug))->assertForbidden();
        $this->post(route('workspace.qr-codes.store', $restaurant->slug), $this->input())->assertForbidden();
        $this->actingAs($manager, 'web')->get(route('workspace.qr-codes.create', $other->slug))->assertNotFound();
        $this->patch(route('workspace.qr-codes.active', [$restaurant->slug, $foreignCode->id]), ['active' => 0])->assertNotFound();
        $this->post(route('workspace.qr-codes.regenerate', [$restaurant->slug, $foreignCode->id]))->assertNotFound();
        $this->put(route('workspace.qr-codes.update', [$restaurant->slug, $foreignCode->id]), $this->input())->assertNotFound();

        $store = route('workspace.qr-codes.store', $restaurant->slug);
        $this->post($store, $this->input(['destination' => 'menu', 'menu_id' => $foreignMenu->id]))
            ->assertSessionHasErrors('menu_id');
        $this->post($store, $this->input(['destination' => 'category', 'menu_category_id' => $foreignCategory->id]))
            ->assertSessionHasErrors('menu_category_id');
        $this->assertDatabaseCount('restaurant_qr_codes', 1);
        $this->assertTrue($foreignCode->refresh()->active);
    }

    public function test_color_policy_target_fields_and_logo_eligibility_are_validated(): void
    {
        $restaurant = $this->restaurant();
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);
        $this->actingAs($owner, 'web');

        $store = route('workspace.qr-codes.store', $restaurant->slug);
        $this->post($store, $this->input(['foreground' => '#eeeeee']))->assertSessionHasErrors('foreground');
        $this->post($store, $this->input(['foreground' => '#ffffff', 'background' => '#000000']))->assertSessionHasErrors('foreground');
        $this->post($store, $this->input(['foreground' => 'var(--theme)']))->assertSessionHasErrors('foreground');
        $this->post($store, $this->input(['destination' => 'table']))->assertForbidden();
        $this->post($store, $this->input(['destination' => 'menu']))->assertSessionHasErrors('menu_id');
        $this->post($store, $this->input(['destination' => 'category']))->assertSessionHasErrors('menu_category_id');
        $this->post($store, $this->input(['use_logo' => 1]))->assertSessionHasErrors('use_logo');
        $this->assertDatabaseCount('restaurant_qr_codes', 0);

        RestaurantSiteImage::factory()->forRestaurant($restaurant)->create(['kind' => 'logo']);
        $this->post($store, $this->input(['use_logo' => 1, 'foreground' => '#001F2B', 'background' => '#F5FFFA']))
            ->assertRedirect(route('workspace.qr-codes.index', $restaurant->slug))->assertSessionHasNoErrors();
        $code = RestaurantQrCode::sole();
        $this->assertTrue($code->use_logo);
        $this->assertSame('#001f2b', $code->foreground);
        $this->assertSame('#f5fffa', $code->background);
    }

    public function test_table_code_does_not_assign_table_when_table_management_is_opted_out(): void
    {
        $restaurant = $this->restaurant();
        $this->enableTableManagement($restaurant);
        $table = $restaurant->tables()->create(['name' => 'Patio']);
        $code = RestaurantQrCode::factory()->for($restaurant)->create([
            'destination' => RestaurantQrDestination::Table,
            'table_id' => $table->id,
            'table_label' => $table->name,
        ]);
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);

        $restaurant->feature_preferences = ['table_management' => false];
        $restaurant->save();

        $this->actingAs($owner, 'web')->put(route('workspace.qr-codes.update', [$restaurant->slug, $code->id]), $this->input([
            'destination' => 'table', 'table_id' => $table->id, 'name' => 'Updated Patio Card',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('/r/garden/menu', app(ResolveRestaurantQrCode::class)->resolve($code->key)['location']);
        $this->get('/r/garden/menu?table_key='.$table->public_key)->assertOk()
            ->assertDontSee('Patio', false);
    }

    public function test_existing_qr_can_keep_its_paused_table_but_cannot_be_reassigned_to_it(): void
    {
        $restaurant = $this->restaurant();
        $this->enableTableManagement($restaurant);
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);
        $table = $restaurant->tables()->create(['name' => 'Patio']);
        $otherTable = $restaurant->tables()->create(['name' => 'Dining']);
        $table->update(['active' => false]);
        $otherTable->update(['active' => false]);
        $code = RestaurantQrCode::factory()->for($restaurant)->create([
            'destination' => RestaurantQrDestination::Table,
            'table_id' => $table->id,
            'table_label' => $table->name,
        ]);

        $this->actingAs($owner, 'web')
            ->get(route('workspace.qr-codes.edit', [$restaurant->slug, $code->id]))
            ->assertOk()->assertSee('Patio (inactive)');
        $this->put(route('workspace.qr-codes.update', [$restaurant->slug, $code->id]), $this->input([
            'destination' => 'table', 'table_id' => $table->id, 'name' => 'Existing Patio QR',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($table->id, $code->fresh()->table_id);

        $this->put(route('workspace.qr-codes.update', [$restaurant->slug, $code->id]), $this->input([
            'destination' => 'table', 'table_id' => $otherTable->id,
        ]))->assertSessionHasErrors('table_id');
        $this->assertSame($table->id, $code->fresh()->table_id);
    }

    public function test_resolver_retains_legacy_links_and_enforces_publication_and_category_availability(): void
    {
        $restaurant = $this->restaurant();
        $alternate = Menu::factory()->for($restaurant)->create();
        $category = $alternate->categories()->create(['name' => 'Starters']);
        $dish = $restaurant->items()->create([
            'name' => 'Tomato toast', 'menu_category_id' => $category->id, 'price_minor' => 900,
        ]);
        $code = RestaurantQrCode::factory()->for($restaurant)->create([
            'destination' => RestaurantQrDestination::Category, 'menu_category_id' => $category->id,
        ]);
        $resolver = app(ResolveRestaurantQrCode::class);
        $this->assertNull($resolver->resolve('unknown'));
        $legacy = $resolver->resolve($restaurant->qr_key);
        $this->assertNull($legacy['code']);
        $this->assertSame('/r/garden/menu', $legacy['location']);
        $this->assertSame('/r/garden/menus/'.$alternate->slug.'#category-'.$category->id, $resolver->resolve($code->key)['location']);

        AvailabilityWindow::create([
            'restaurant_id' => $restaurant->id, 'menu_category_id' => $category->id,
            'iso_weekday' => 1, 'starts_at_minute' => 10 * 60, 'ends_at_minute' => 11 * 60,
        ]);
        $open = CarbonImmutable::parse('2026-11-30 10:30:00', 'Asia/Kolkata');
        $this->assertNotNull($resolver->resolve($code->key, $open));
        $this->assertNull($resolver->resolve($code->key, $open->addHour()));

        $dish->delete();
        $this->assertNull($resolver->resolve($code->key, $open));
        $dish->restore();
        $alternate->update(['enabled' => false]);
        $this->assertNull($resolver->resolve($code->key, $open));
        $alternate->update(['enabled' => true]);
        $category->delete();
        $this->assertNull($resolver->resolve($code->key, $open));
        $category->restore();

        $restaurant->update(['slug' => 'garden-patio']);
        $this->assertSame('/r/garden-patio/menu', $resolver->resolve($restaurant->qr_key)['location']);
        $this->assertNotNull($resolver->resolve($code->key, $open));
        $restaurant->update(['published_at' => null]);
        $this->assertNull($resolver->resolve($restaurant->qr_key));
        $this->assertNull($resolver->resolve($code->key, $open));
    }

    public function test_database_rejects_a_cross_tenant_menu_assignment(): void
    {
        $restaurant = $this->restaurant();
        $foreign = $this->restaurant('other');

        $this->expectException(QueryException::class);

        RestaurantQrCode::factory()->for($restaurant)->create([
            'destination' => RestaurantQrDestination::Menu,
            'menu_id' => $foreign->defaultMenu->id,
        ]);
    }

    private function restaurant(string $slug = 'garden'): Restaurant
    {
        return Restaurant::create(['name' => 'Garden', 'slug' => $slug, 'published_at' => now()]);
    }

    private function enableTableManagement(Restaurant $restaurant): void
    {
        $snapshot = $restaurant->planSnapshot();
        $snapshot['features']['table_management'] = true;
        $restaurant->forceFill([
            'restaurant_plan_snapshot' => $snapshot,
            'feature_preferences' => ['table_management' => true],
        ])->save();
    }

    /** @return array<string, mixed> */
    private function input(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Entrance card',
            'destination' => 'default_menu',
            'foreground' => '#000000',
            'background' => '#ffffff',
        ];
    }
}
