<?php

namespace Tests\Feature;

use App\Domain\Restaurants\ManageRestaurantCatalog;
use App\Models\Menu;
use App\Models\Restaurant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RestaurantCatalogUpgradeTest extends TestCase
{
    use DatabaseMigrations;

    private const CATALOG_MIGRATION = 'database/migrations/2026_11_30_000007_add_multiple_restaurant_menus.php';

    protected function migrateFreshUsing(): array
    {
        return ['--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => basename($path) < basename(self::CATALOG_MIGRATION),
        )), '--realpath' => true];
    }

    public function test_upgrade_backfills_existing_public_and_archived_records_without_changing_qr_or_money(): void
    {
        Storage::fake('local');
        [$restaurantId, $qrKey] = $this->insertLegacyRestaurant('green-room', published: true);
        [$draftId, $draftQr] = $this->insertLegacyRestaurant('draft-cafe');
        $publishedCategory = $this->insertLegacyCategory($restaurantId, 'Lunch', 3);
        $hiddenCategory = $this->insertLegacyCategory($restaurantId, 'Secret', 2, enabled: false);
        $this->insertLegacyCategory($restaurantId, 'Archived', 1, archived: true);
        $draftCategory = $this->insertLegacyCategory($draftId, 'Draft', 1);
        $image = "restaurants/$restaurantId/DishImage.jpg";
        Storage::disk('local')->put($image, 'image contents');
        $item = $this->insertLegacyItem($restaurantId, $publishedCategory, 'Tomato toast', 24005, $image);
        $archivedItem = $this->insertLegacyItem($restaurantId, $publishedCategory, 'Archived dish', 0, archived: true);
        $this->insertLegacyItem($restaurantId, $hiddenCategory, 'Secret dish', 100);
        $this->insertLegacyItem($draftId, $draftCategory, 'Draft dish', 0);

        $this->migrateCatalog();
        $this->artisan('migrate', ['--path' => self::CATALOG_MIGRATION, '--no-interaction' => true])->assertSuccessful();
        $restaurant = Restaurant::findOrFail($restaurantId);
        $menu = $restaurant->defaultMenu()->sole();

        $this->assertSame(1, $restaurant->menus()->count());
        $this->assertSame(3, $menu->categories()->withTrashed()->count());
        $this->assertSame($item, $menu->categories()->findOrFail($publishedCategory)->placedItems()->sole()->id);
        $this->assertDatabaseHas('menu_category_item', [
            'restaurant_id' => $restaurantId, 'menu_category_id' => $publishedCategory, 'menu_item_id' => $archivedItem,
        ]);
        $this->assertDatabaseHas('menu_items', ['id' => $item, 'price_minor' => 24005, 'image' => $image]);
        $this->assertDatabaseCount('menus', 2);
        $this->assertDatabaseCount('menu_category_item', 4);
        $this->assertSame($qrKey, $restaurant->qr_key);

        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $this->get("/q/$qrKey")->assertRedirect('/r/green-room/menu');
        $this->get("/q/$draftQr")->assertNotFound();
        $this->get('/r/green-room/menu')->assertOk()->assertSee('Tomato toast')
            ->assertDontSee('Secret dish')->assertDontSee('Archived dish');
        $this->get('/r/green-room/media/DishImage.jpg')->assertOk();
        $publicId = $restaurant->items()->findOrFail($item)->public_id;
        $this->assertTrue(Str::isUlid($publicId));
        $this->get(route('menu.dish', ['green-room', $publicId]))->assertOk()->assertSee('Tomato toast');
        $this->get('/r/draft-cafe/menu')->assertNotFound();

        $restaurant->update(['slug' => 'green-room-new']);
        $this->get("/q/$qrKey")->assertRedirect('/r/green-room-new/menu');
    }

    public function test_eloquent_creates_defaults_and_supports_ordered_reusable_dishes(): void
    {
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $catalog = app(ManageRestaurantCatalog::class);
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room']);
        $default = $restaurant->defaultMenu()->sole();
        $second = Menu::factory()->for($restaurant)->create();
        $primaryCategory = $restaurant->categories()->create(['name' => 'Breakfast']);
        $secondCategory = $second->categories()->create(['name' => 'Lunch']);
        $item = $restaurant->items()->create([
            'menu_category_id' => $primaryCategory->id, 'name' => 'Soup', 'price_minor' => 12005,
        ]);
        $other = $restaurant->items()->create([
            'menu_category_id' => $secondCategory->id, 'name' => 'Salad', 'price_minor' => 750,
        ]);

        $this->assertSame($default->id, $primaryCategory->menu_id);
        $this->assertSame($restaurant->id, $secondCategory->restaurant_id);
        $this->assertSame($item->id, $primaryCategory->placedItems()->sole()->id);
        $catalog->placeItem($secondCategory, $item, 5);
        $catalog->placeItem($secondCategory, $item, 10);
        $this->assertSame([$other->id, $item->id], $secondCategory->placedItems()->pluck('menu_items.id')->all());
        $this->assertSame(2, $item->placedCategories()->count());

        $catalog->makeDefault($restaurant, $second);
        $this->assertSame($second->id, $restaurant->defaultMenu()->sole()->id);
        $this->assertFalse($default->refresh()->is_default);

        $catalog->removePlacement($secondCategory, $item);
        $this->assertSame($primaryCategory->id, $item->placedCategories()->sole()->id);
        $staleItem = $item->fresh();
        $restaurant->getConnection()->transaction(function () use ($item, $primaryCategory, $secondCategory, $catalog): void {
            $item->update(['menu_category_id' => $secondCategory->id]);
            $catalog->syncPrimaryPlacement($item, $primaryCategory->id);
        });
        $this->assertSame($secondCategory->id, $item->placedCategories()->sole()->id);

        try {
            $catalog->removePlacement($secondCategory, $staleItem);
            $this->fail('Removing the current primary placement must fail.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertSame($secondCategory->id, $item->placedCategories()->sole()->id);
    }

    public function test_database_rejects_a_placement_linked_to_a_different_restaurant(): void
    {
        [$restaurantId] = $this->insertLegacyRestaurant('first');
        [$otherId] = $this->insertLegacyRestaurant('second');
        $category = $this->insertLegacyCategory($restaurantId, 'Main', 0);
        $otherCategory = $this->insertLegacyCategory($otherId, 'Main', 0);
        $item = $this->insertLegacyItem($otherId, $otherCategory, 'Toast', 100);
        $this->migrateCatalog();

        $this->expectException(QueryException::class);
        DB::table('menu_category_item')->insert([
            'restaurant_id' => $restaurantId, 'menu_category_id' => $category, 'menu_item_id' => $item,
        ]);
    }

    public function test_database_rejects_a_category_linked_to_a_different_restaurants_menu(): void
    {
        [$restaurantId] = $this->insertLegacyRestaurant('first');
        [$otherId] = $this->insertLegacyRestaurant('second');
        $category = $this->insertLegacyCategory($restaurantId, 'Main', 0);
        $this->migrateCatalog();

        $this->expectException(QueryException::class);
        DB::table('menu_categories')->where('id', $category)->update([
            'menu_id' => DB::table('menus')->where('restaurant_id', $otherId)->value('id'),
        ]);
    }

    public function test_database_rejects_a_second_default_menu(): void
    {
        [$restaurantId] = $this->insertLegacyRestaurant('first');
        $this->migrateCatalog();

        $this->expectException(QueryException::class);
        DB::table('menus')->insert([
            'restaurant_id' => $restaurantId, 'name' => 'Another default', 'slug' => 'another', 'is_default' => true,
        ]);
    }

    private function migrateCatalog(): void
    {
        $this->artisan('migrate', ['--path' => self::CATALOG_MIGRATION, '--no-interaction' => true])->assertSuccessful();
    }

    /** @return array{int, string} */
    private function insertLegacyRestaurant(string $slug, bool $published = false): array
    {
        $key = (string) Str::ulid();
        $id = DB::table('restaurants')->insertGetId([
            'name' => Str::headline($slug), 'slug' => $slug, 'qr_key' => $key,
            'published_at' => $published ? now() : null,
        ]);

        return [$id, $key];
    }

    private function insertLegacyCategory(int $restaurant, string $name, int $position, bool $enabled = true, bool $archived = false): int
    {
        return DB::table('menu_categories')->insertGetId([
            'restaurant_id' => $restaurant, 'name' => $name, 'position' => $position,
            'enabled' => $enabled, 'deleted_at' => $archived ? now() : null,
        ]);
    }

    private function insertLegacyItem(
        int $restaurant,
        int $category,
        string $name,
        int $price,
        ?string $image = null,
        bool $archived = false,
    ): int {
        return DB::table('menu_items')->insertGetId([
            'restaurant_id' => $restaurant, 'menu_category_id' => $category,
            'name' => $name, 'price_minor' => $price, 'image' => $image, 'deleted_at' => $archived ? now() : null,
        ]);
    }
}
