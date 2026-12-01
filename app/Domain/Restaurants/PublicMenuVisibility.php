<?php

namespace App\Domain\Restaurants;

use App\Domain\Availability\MenuAvailability;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Restaurant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

class PublicMenuVisibility
{
    public function __construct(private readonly MenuAvailability $availability) {}

    /** @return Collection<int, Menu> */
    public function menus(Restaurant $restaurant, CarbonInterface $at): Collection
    {
        $menus = $restaurant->menus()->where('enabled', true)->orderBy('position')->orderBy('id')->get();
        $open = $this->availability->availableFor($restaurant, $menus, $at);

        return $menus->filter(fn (Menu $menu): bool => $open[MenuAvailability::key($menu)] ?? false);
    }

    /** @param Collection<int, MenuCategory> $categories
     *  @return Collection<int, MenuCategory> */
    public function categories(Restaurant $restaurant, Collection $categories, CarbonInterface $at): Collection
    {
        $open = $this->availability->availableFor($restaurant, $categories, $at);

        return $categories->filter(fn (MenuCategory $category): bool => $open[MenuAvailability::key($category)] ?? false);
    }

    /** @return list<int> */
    public function categoryIds(Restaurant $restaurant, ?CarbonInterface $at = null): array
    {
        $at ??= now();
        $menuIds = $this->menus($restaurant, $at)->modelKeys();
        $candidates = $restaurant->categories()->whereIn('menu_id', $menuIds)->where('enabled', true)->get();

        return $this->categories($restaurant, $candidates, $at)->modelKeys();
    }
}
