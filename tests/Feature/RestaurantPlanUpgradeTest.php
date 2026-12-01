<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantPlanUpgradeTest extends TestCase
{
    use DatabaseMigrations;

    private const PLAN_MIGRATION = 'database/migrations/2026_12_01_162530_create_restaurant_plans_table.php';

    protected function migrateFreshUsing(): array
    {
        return ['--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => basename($path) < basename(self::PLAN_MIGRATION),
        )), '--realpath' => true];
    }

    public function test_existing_restaurants_receive_starter_during_plan_migration_and_new_restaurants_use_active_starter(): void
    {
        $restaurantId = DB::table('restaurants')->insertGetId([
            'name' => 'Restaurant from before plans',
            'slug' => 'restaurant-before-plans',
            'qr_key' => (string) Str::ulid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('migrate', ['--path' => self::PLAN_MIGRATION, '--no-interaction' => true])
            ->assertSuccessful();

        $existing = Restaurant::query()->with('plan')->findOrFail($restaurantId);
        $this->assertSame('starter', $existing->plan->slug);
        $this->assertNotNull($existing->restaurant_plan_id);

        $new = Restaurant::create(['name' => 'New restaurant', 'slug' => 'new-restaurant']);
        $this->assertSame('starter', $new->plan->slug);
        $this->assertTrue($new->plan->active);
    }
}
