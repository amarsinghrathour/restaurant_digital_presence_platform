<?php

namespace Tests\Feature;

use App\Domain\Availability\MenuAvailability;
use App\Domain\Restaurants\RestaurantRole;
use App\Models\AvailabilityWindow;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MenuAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekly_schedule_uses_the_local_calendar_and_half_open_overnight_boundaries(): void
    {
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden']);
        $menu = Menu::factory()->for($restaurant)->create();
        $category = $restaurant->categories()->create(['name' => 'Starters', 'menu_id' => $menu->id]);
        $this->window($restaurant, $menu, [
            'iso_weekday' => 1, 'starts_at_minute' => 22 * 60, 'ends_at_minute' => 2 * 60,
        ]);

        $availability = app(MenuAvailability::class);
        $this->assertFalse($availability->available($restaurant, $menu, CarbonImmutable::parse('2026-11-30 16:29:59 UTC')));
        $this->assertTrue($availability->available($restaurant, $menu, CarbonImmutable::parse('2026-11-30 16:30:00 UTC')));
        $this->assertTrue($availability->available($restaurant, $menu, CarbonImmutable::parse('2026-11-30 20:29:59 UTC')));
        $this->assertFalse($availability->available($restaurant, $menu, CarbonImmutable::parse('2026-11-30 20:30:00 UTC')));
        $this->assertTrue($availability->available($restaurant, $category, CarbonImmutable::parse('2026-11-30 20:30:00 UTC')));
    }

    public function test_dated_closures_override_overnight_carry_and_special_opening_replaces_weekly_hours(): void
    {
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden']);
        $menu = Menu::factory()->for($restaurant)->create();
        $category = $restaurant->categories()->create(['name' => 'Starters', 'menu_id' => $menu->id]);
        $this->window($restaurant, $category, ['iso_weekday' => 1, 'starts_at_minute' => 22 * 60, 'ends_at_minute' => 2 * 60]);
        $this->window($restaurant, $category, ['iso_weekday' => 2, 'starts_at_minute' => 10 * 60, 'ends_at_minute' => 12 * 60]);
        $this->window($restaurant, $category, ['iso_weekday' => 3, 'starts_at_minute' => 10 * 60, 'ends_at_minute' => 12 * 60]);
        $this->window($restaurant, $category, [
            'iso_weekday' => null, 'local_date' => '2026-12-01', 'starts_at_minute' => null, 'ends_at_minute' => null,
        ]);
        $this->window($restaurant, $category, [
            'iso_weekday' => null, 'local_date' => '2026-12-02', 'starts_at_minute' => 22 * 60, 'ends_at_minute' => 2 * 60,
        ]);

        $availability = app(MenuAvailability::class);
        foreach (['2026-12-01 00:30', '2026-12-01 10:30', '2026-12-02 10:30', '2026-12-03 02:00'] as $when) {
            $this->assertFalse($availability->available($restaurant, $category, CarbonImmutable::parse($when, 'Asia/Kolkata')));
        }
        foreach (['2026-12-02 22:00', '2026-12-03 00:30'] as $when) {
            $this->assertTrue($availability->available($restaurant, $category, CarbonImmutable::parse($when, 'Asia/Kolkata')));
        }

        $this->window($restaurant, $category, [
            'iso_weekday' => null, 'local_date' => '2026-12-07', 'starts_at_minute' => null, 'ends_at_minute' => null,
        ]);
        $this->assertFalse($availability->available(
            $restaurant, $category, CarbonImmutable::parse('2026-12-08 00:30', 'Asia/Kolkata'),
        ));
    }

    public function test_both_repeated_clock_occurrences_match_and_skipped_clock_time_has_no_instants(): void
    {
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden'])
            ->forceFill(['timezone' => 'America/New_York']);
        $restaurant->save();
        $menu = Menu::factory()->for($restaurant)->create();
        $weekly = $this->window($restaurant, $menu, ['iso_weekday' => 7, 'starts_at_minute' => 70, 'ends_at_minute' => 80]);
        $availability = app(MenuAvailability::class);

        $this->assertTrue($availability->available($restaurant, $menu, CarbonImmutable::parse('2026-11-01 05:15:00 UTC')));
        $this->assertTrue($availability->available($restaurant, $menu, CarbonImmutable::parse('2026-11-01 06:15:00 UTC')));
        $this->assertFalse($availability->available($restaurant, $menu, CarbonImmutable::parse('2026-11-01 06:20:00 UTC')));

        $weekly->update(['starts_at_minute' => 130, 'ends_at_minute' => 140]);

        $this->assertFalse($availability->available($restaurant, $menu, CarbonImmutable::parse('2026-03-08 06:59:59 UTC')));
        $this->assertFalse($availability->available($restaurant, $menu, CarbonImmutable::parse('2026-03-08 07:00:00 UTC')));
    }

    public function test_only_tenant_menu_editors_can_change_schedules_and_conflicting_overrides_fail(): void
    {
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden']);
        $other = Restaurant::create(['name' => 'Farm', 'slug' => 'farm']);
        $menu = Menu::factory()->for($restaurant)->create();
        $foreignMenu = Menu::factory()->for($other)->create();
        $viewer = User::factory()->create();
        $editor = User::factory()->create();
        $manager = User::factory()->create();
        $owner = User::factory()->create();
        $restaurant->users()->attach($viewer, ['role' => RestaurantRole::Viewer->value]);
        $restaurant->users()->attach($editor, ['role' => RestaurantRole::MenuEditor->value]);
        $restaurant->users()->attach($manager, ['role' => RestaurantRole::Manager->value]);
        $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);
        $store = route('availability.store', [$restaurant->slug, 'menu', $menu->id]);
        $show = route('availability.show', [$restaurant->slug, 'menu', $menu->id]);
        $index = route('availability.index', $restaurant->slug);
        $timezone = route('availability.timezone', $restaurant->slug);
        $closure = ['kind' => 'closure', 'local_date' => '2026-12-01'];

        $this->post($store, $closure)->assertRedirect(route('filament.restaurant.auth.login'));
        $this->actingAs($viewer, 'web')->get($index)->assertForbidden();
        $this->post($store, $closure)->assertForbidden();
        $this->patch($timezone, ['timezone' => 'America/New_York'])->assertForbidden();
        $this->actingAs($manager, 'web')->get($index)->assertOk()->assertSee($menu->name);
        $this->actingAs($owner, 'web')->get($show)->assertOk()->assertSee('Scheduled hours');
        $this->actingAs($editor, 'web')->get($show)->assertOk();
        $this->post(route('availability.store', [$restaurant->slug, 'menu', $foreignMenu->id]), $closure)->assertNotFound();
        $this->post(route('availability.store', [$other->slug, 'menu', $foreignMenu->id]), $closure)->assertNotFound();
        $this->post($store, $closure + ['menu_id' => $foreignMenu->id, 'restaurant_id' => $other->id])->assertRedirect($show);
        $added = AvailabilityWindow::sole();
        $this->assertSame($menu->id, $added->menu_id);

        $this->from($show)->post($store, ['kind' => 'opening', 'local_date' => '2026-12-01', 'starts_at' => '08:00', 'ends_at' => '12:00'])
            ->assertRedirect($show)->assertSessionHasErrors('local_date');
        $this->post($store, ['kind' => 'weekly', 'iso_weekday' => 1, 'starts_at' => '00:00', 'ends_at' => '00:00'])
            ->assertSessionHasErrors('ends_at');
        $this->post($store, ['kind' => 'weekly', 'iso_weekday' => 1, 'starts_at' => '00:00', 'ends_at' => '24:00'])
            ->assertRedirect($show);
        $this->from($index)->patch($timezone, ['timezone' => 'GMT+99'])->assertSessionHasErrors('timezone');
        $this->patch($timezone, ['timezone' => 'America/New_York'])->assertRedirect($index);
        $this->assertSame('America/New_York', $restaurant->refresh()->timezone);
        $this->assertDatabaseHas('restaurant_audit_entries', ['action' => 'menu.timezone_changed', 'actor_id' => $editor->id]);

        $foreignWindow = $this->window($other, $foreignMenu);
        $this->delete(route('availability.destroy', [$restaurant->slug, 'menu', $menu->id, $foreignWindow->id]))->assertNotFound();
        $this->delete(route('availability.destroy', [$restaurant->slug, 'menu', $menu->id, $added->id]))->assertRedirect($show);
        $this->assertModelMissing($added);
    }

    public function test_database_rejects_a_schedule_reference_to_another_tenant(): void
    {
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden']);
        $other = Restaurant::create(['name' => 'Farm', 'slug' => 'farm']);
        $foreignMenu = Menu::factory()->for($other)->create();
        $this->assertFalse(app(MenuAvailability::class)->available($restaurant, $foreignMenu));
        $this->expectException(QueryException::class);

        $this->window($restaurant, $foreignMenu);
    }

    public function test_public_menu_and_media_enforce_both_available_menu_and_category(): void
    {
        Storage::fake('local');
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden', 'published_at' => now()]);
        $category = $restaurant->categories()->create(['name' => 'Starters']);
        $menu = $category->menu;
        $path = 'restaurants/'.$restaurant->id.'/test.jpg';
        Storage::disk('local')->put($path, 'menu-image');
        $restaurant->items()->create([
            'name' => 'Tomato toast', 'menu_category_id' => $category->id, 'price_minor' => 200, 'image' => $path,
        ]);
        $this->window($restaurant, $category, ['iso_weekday' => 1, 'starts_at_minute' => 9 * 60, 'ends_at_minute' => 12 * 60]);
        $this->window($restaurant, $menu, ['iso_weekday' => 1, 'starts_at_minute' => 10 * 60, 'ends_at_minute' => 13 * 60]);

        $this->travelTo(CarbonImmutable::parse('2026-11-30 09:30', 'Asia/Kolkata'));
        $this->get('/r/garden/menu')->assertOk()->assertDontSee('Tomato toast');
        $this->get('/r/garden/media/test.jpg')->assertNotFound();
        $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00', 'Asia/Kolkata'));
        $this->get('/r/garden/menu')->assertOk()->assertSee('Tomato toast');
        $this->get('/r/garden/media/test.jpg')->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-11-30 12:00', 'Asia/Kolkata'));
        $this->get('/r/garden/menu')->assertOk()->assertDontSee('Tomato toast');
        $this->get('/r/garden/media/test.jpg')->assertNotFound();
    }

    private function window(Restaurant $restaurant, Menu|MenuCategory $subject, array $attributes = []): AvailabilityWindow
    {
        return AvailabilityWindow::factory()->create($attributes + [
            'restaurant_id' => $restaurant->id,
            $subject instanceof Menu ? 'menu_id' : 'menu_category_id' => $subject->id,
        ]);
    }
}
