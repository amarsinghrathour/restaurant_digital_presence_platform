<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('slug', 100);
            $table->unsignedInteger('position')->default(0);
            $table->boolean('enabled')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedBigInteger('default_restaurant_id')
                ->virtualAs('case when is_default = 1 then restaurant_id else null end')
                ->unique();
            $table->timestamps();
            $table->unique(['restaurant_id', 'slug']);
            $table->unique(['restaurant_id', 'id']);
            $table->index(['restaurant_id', 'enabled', 'position']);
        });

        Schema::table('menu_categories', function (Blueprint $table) {
            $table->unsignedBigInteger('menu_id')->nullable();
            $table->foreign(['restaurant_id', 'menu_id'])
                ->references(['restaurant_id', 'id'])->on('menus');
            $table->index(['restaurant_id', 'menu_id', 'enabled', 'position'], 'categories_menu_visibility_idx');
        });

        Schema::table('menu_items', function (Blueprint $table) {
            $table->unique(['restaurant_id', 'id']);
        });

        Schema::create('menu_category_item', function (Blueprint $table) {
            $table->unsignedBigInteger('restaurant_id');
            $table->unsignedBigInteger('menu_category_id');
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedInteger('position')->default(0);
            $table->primary(['menu_category_id', 'menu_item_id']);
            $table->foreign(['restaurant_id', 'menu_category_id'], 'placements_tenant_category_fk')
                ->references(['restaurant_id', 'id'])->on('menu_categories')->cascadeOnDelete();
            $table->foreign(['restaurant_id', 'menu_item_id'], 'placements_tenant_item_fk')
                ->references(['restaurant_id', 'id'])->on('menu_items')->cascadeOnDelete();
            $table->index(['menu_category_id', 'position', 'menu_item_id'], 'placements_order_idx');
        });

        DB::transaction(function () {
            DB::table('restaurants')->select('id')->chunkById(250, function ($restaurants) {
                $now = now();
                $menus = $restaurants->map(fn (object $restaurant): array => [
                    'restaurant_id' => $restaurant->id,
                    'name' => 'Menu',
                    'slug' => 'menu',
                    'is_default' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();
                DB::table('menus')->upsert($menus, ['restaurant_id', 'slug'], ['slug']);

                DB::table('menus')->whereIn('restaurant_id', $restaurants->pluck('id'))
                    ->where('is_default', true)->get(['id', 'restaurant_id'])
                    ->each(function (object $menu) {
                        DB::table('menu_categories')->where('restaurant_id', $menu->restaurant_id)
                            ->whereNull('menu_id')->update(['menu_id' => $menu->id]);
                    });
            });

            DB::table('menu_category_item')->insertUsing(
                ['restaurant_id', 'menu_category_id', 'menu_item_id'],
                DB::table('menu_items')->select('restaurant_id', 'menu_category_id', 'id'),
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_category_item');

        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropUnique(['restaurant_id', 'id']);
        });

        Schema::table('menu_categories', function (Blueprint $table) {
            $table->dropForeign(['restaurant_id', 'menu_id']);
            $table->dropIndex('categories_menu_visibility_idx');
            $table->dropColumn('menu_id');
        });

        Schema::dropIfExists('menus');
    }
};
