<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantPlanUpgradeTest extends TestCase
{
    use DatabaseMigrations;

    private const PLAN_MIGRATION = 'database/migrations/2026_12_01_162530_create_restaurant_plans_table.php';

    private const SNAPSHOT_MIGRATION = 'database/migrations/2026_12_08_044050_add_restaurant_plan_snapshot_to_restaurants_table.php';

    private const PLAN_LIFECYCLE_MIGRATION = 'database/migrations/2026_12_08_060328_add_duration_days_to_restaurant_plans_and_expiry_to_restaurants_table.php';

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

        $this->artisan('migrate', ['--path' => self::SNAPSHOT_MIGRATION, '--no-interaction' => true])
            ->assertSuccessful();

        $this->artisan('migrate', ['--path' => self::PLAN_LIFECYCLE_MIGRATION, '--no-interaction' => true])
            ->assertSuccessful();

        $existing->refresh();
        $this->assertSame('Starter', $existing->restaurant_plan_snapshot['name']);
        $this->assertSame('starter', $existing->restaurant_plan_snapshot['slug']);
        $this->assertSame(100, $existing->restaurant_plan_snapshot['max_dishes']);

        $new = Restaurant::create(['name' => 'New restaurant', 'slug' => 'new-restaurant']);
        $this->assertSame('starter', $new->plan->slug);
        $this->assertTrue($new->plan->active);
        $this->assertSame('Starter', $new->restaurant_plan_snapshot['name']);
    }

    public function test_snapshot_migration_recovers_when_the_column_exists_but_backfill_did_not_run(): void
    {
        $restaurantId = DB::table('restaurants')->insertGetId([
            'name' => 'Restaurant with interrupted plan upgrade',
            'slug' => 'restaurant-interrupted-plan-upgrade',
            'qr_key' => (string) Str::ulid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('migrate', ['--path' => self::PLAN_MIGRATION, '--no-interaction' => true])
            ->assertSuccessful();
        Schema::table('restaurants', function (Blueprint $table): void {
            $table->json('restaurant_plan_snapshot')->nullable();
        });

        $this->artisan('migrate', ['--path' => self::SNAPSHOT_MIGRATION, '--no-interaction' => true])
            ->assertSuccessful();

        $restaurant = Restaurant::query()->findOrFail($restaurantId);
        $this->assertSame('Starter', $restaurant->restaurant_plan_snapshot['name']);
        $this->assertNotNull($restaurant->restaurant_plan_snapshot['assigned_at']);
    }
}
