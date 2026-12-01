<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Domain\Themes\ManageRestaurantTheme;
use App\Domain\Themes\MenuTheme;
use App\Models\Restaurant;
use App\Models\ThemePublication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class RestaurantThemeUpgradeTest extends TestCase
{
    use DatabaseMigrations;

    private const THEME_MIGRATION = 'database/migrations/2026_12_01_000014_create_restaurant_theme_publications.php';

    protected function migrateFreshUsing(): array
    {
        return ['--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => basename($path) !== basename(self::THEME_MIGRATION),
        )), '--realpath' => true];
    }

    public function test_existing_public_theme_is_preserved_and_can_be_restored(): void
    {
        $legacy = ['version' => 1, 'preset' => 'luxury', 'layout' => 'grid', 'accent' => '#123456'];
        $publishedAt = now()->subDay()->startOfSecond();
        $restaurant = Restaurant::create([
            'name' => 'Published Tableleaf', 'slug' => 'published-tableleaf', 'published_at' => $publishedAt,
            'theme_published' => $legacy, 'description' => 'Previous introduction',
        ]);
        Restaurant::create([
            'name' => 'Unpublished Tableleaf', 'slug' => 'unpublished-tableleaf', 'theme_draft' => $legacy,
        ]);
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);

        $this->artisan('migrate', ['--path' => self::THEME_MIGRATION])->assertSuccessful();
        $this->assertSame(MenuTheme::resolve($legacy), MenuTheme::resolve($restaurant->refresh()->theme_published));
        $baseline = ThemePublication::sole();
        $this->assertSame($restaurant->id, $baseline->restaurant_id);
        $this->assertSame(0, $baseline->revision);
        $this->assertEquals($legacy, $baseline->configuration);
        $this->assertSame($publishedAt->toDateTimeString(), $baseline->created_at->toDateTimeString());

        $studio = app(ManageRestaurantTheme::class);
        $studio->publish($restaurant, $owner, 0, ['preset' => 'garden']);
        $restored = $studio->rollback($restaurant, $owner, 1, $baseline->id);

        $this->assertEquals($legacy, $restored->theme_published);
        $this->assertSame('Previous introduction', $restored->description);
        $this->assertSame(2, (int) $restored->theme_revision);
    }
}
