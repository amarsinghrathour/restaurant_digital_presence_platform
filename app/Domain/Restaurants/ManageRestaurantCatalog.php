<?php

namespace App\Domain\Restaurants;

use App\Domain\Plans\EnforceRestaurantPlanLimit;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;

class ManageRestaurantCatalog
{
    public function __construct(private readonly EnforceRestaurantPlanLimit $planLimits) {}

    public function ensureDefaultMenu(Restaurant $restaurant): Menu
    {
        return $restaurant->getConnection()->transaction(function () use ($restaurant): Menu {
            $restaurant->newQuery()->lockForUpdate()->findOrFail($restaurant->getKey());

            return $restaurant->defaultMenu()->first() ?? $restaurant->menus()->forceCreate([
                'name' => 'Menu',
                'slug' => 'menu',
                'is_default' => true,
            ]);
        });
    }

    /** @param array{name: string, slug: string, enabled?: bool, position?: int} $attributes */
    public function createMenu(Restaurant $restaurant, User $actor, array $attributes): Menu
    {
        return $restaurant->getConnection()->transaction(function () use ($restaurant, $actor, $attributes): Menu {
            $current = $restaurant->newQuery()->lockForUpdate()->findOrFail($restaurant->getKey());
            abort_unless($actor->restaurantRole($current)?->canEditMenu(), 403);
            $this->planLimits->ensureAvailable($current, 'menus');

            return $current->menus()->create($attributes);
        });
    }

    public function makeDefault(Restaurant $restaurant, Menu $menu): void
    {
        $restaurant->getConnection()->transaction(function () use ($restaurant, $menu): void {
            $restaurant->newQuery()->lockForUpdate()->findOrFail($restaurant->getKey());
            $target = $restaurant->menus()->findOrFail($menu->getKey());

            if ($target->is_default) {
                return;
            }

            $restaurant->defaultMenu()->update(['is_default' => false]);
            $target->forceFill(['is_default' => true])->save();
        });
        $restaurant->unsetRelation('defaultMenu');
    }

    public function placeItem(MenuCategory $category, MenuItem $item, int $position = 0): void
    {
        $this->validatePlacement($category, $item);
        $this->writePlacement($item, $category->getKey(), $position, ['position']);
    }

    public function removePlacement(MenuCategory $category, MenuItem $item): void
    {
        $this->validatePlacement($category, $item);
        $item->getConnection()->transaction(function () use ($category, $item): void {
            $current = $item->newQuery()->where('restaurant_id', $item->restaurant_id)
                ->lockForUpdate()->findOrFail($item->getKey());
            abort_if((int) $current->menu_category_id === (int) $category->getKey(), 409, 'Change the primary category before removing this placement.');

            $item->getConnection()->table('menu_category_item')
                ->where('restaurant_id', $item->restaurant_id)
                ->where('menu_category_id', $category->getKey())
                ->where('menu_item_id', $item->getKey())->delete();
        });
    }

    public function syncPrimaryPlacement(MenuItem $item, ?int $previousCategoryId = null): void
    {
        $item->getConnection()->transaction(function () use ($item, $previousCategoryId): void {
            $this->writePlacement($item, (int) $item->menu_category_id, 0, ['menu_item_id']);

            if ($previousCategoryId !== null && $previousCategoryId !== (int) $item->menu_category_id) {
                $item->getConnection()->table('menu_category_item')
                    ->where('restaurant_id', $item->restaurant_id)
                    ->where('menu_category_id', $previousCategoryId)
                    ->where('menu_item_id', $item->getKey())->delete();
            }
        });
    }

    private function validatePlacement(MenuCategory $category, MenuItem $item): void
    {
        abort_unless($category->exists && $item->exists, 404);
        abort_unless((int) $category->restaurant_id === (int) $item->restaurant_id, 404);
        abort_if($category->trashed() || $item->trashed(), 404);
    }

    /** @param list<string> $columnsToUpdate */
    private function writePlacement(MenuItem $item, int $categoryId, int $position, array $columnsToUpdate): void
    {
        $item->getConnection()->table('menu_category_item')->upsert([[
            'restaurant_id' => $item->restaurant_id,
            'menu_category_id' => $categoryId,
            'menu_item_id' => $item->getKey(),
            'position' => $position,
        ]], ['menu_category_id', 'menu_item_id'], $columnsToUpdate);
    }
}
