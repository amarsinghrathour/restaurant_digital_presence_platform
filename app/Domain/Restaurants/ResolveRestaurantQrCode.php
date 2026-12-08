<?php

namespace App\Domain\Restaurants;

use App\Domain\Availability\MenuAvailability;
use App\Models\Menu;
use App\Models\Restaurant;
use App\Models\RestaurantQrCode;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

class ResolveRestaurantQrCode
{
    public function __construct(private readonly MenuAvailability $availability) {}

    /** @return array{restaurant: Restaurant, code: RestaurantQrCode|null, location: string}|null */
    public function resolve(string $key, ?CarbonInterface $at = null): ?array
    {
        if (! Str::isUlid($key)) {
            return null;
        }

        $key = strtoupper($key);
        $code = RestaurantQrCode::where('key', $key)->first();
        if ($code === null) {
            $restaurant = Restaurant::where('qr_key', $key)->whereNotNull('published_at')->first();

            return $restaurant === null ? null : [
                'restaurant' => $restaurant,
                'code' => null,
                'location' => $this->menuLocation($restaurant),
            ];
        }

        if (! $code->active) {
            return null;
        }

        $restaurant = $code->restaurant()->whereNotNull('published_at')->first();
        if ($restaurant === null) {
            return null;
        }

        $location = $this->targetLocation($restaurant, $code, $at ?? now());

        return $location === null ? null : compact('restaurant', 'code', 'location');
    }

    private function targetLocation(Restaurant $restaurant, RestaurantQrCode $code, CarbonInterface $at): ?string
    {
        return match ($code->destination) {
            RestaurantQrDestination::DefaultMenu => $this->availableDefaultMenuLocation($restaurant, $at),
            RestaurantQrDestination::Menu => $this->specificMenuLocation($restaurant, $code, $at),
            RestaurantQrDestination::Category => $this->categoryLocation($restaurant, $code, $at),
            RestaurantQrDestination::Table => $this->tableLocation($restaurant, $code, $at),
        };
    }

    private function tableLocation(Restaurant $restaurant, RestaurantQrCode $code, CarbonInterface $at): ?string
    {
        $location = $code->menu_id === null
            ? $this->availableDefaultMenuLocation($restaurant, $at)
            : $this->specificMenuLocation($restaurant, $code, $at);
        if ($location === null) {
            return null;
        }

        if (! $restaurant->serviceFeatureEnabled('table_management')) {
            return $location;
        }

        $table = $restaurant->tables()->whereKey($code->table_id)->where('active', true)->first();
        if ($table === null) {
            return $location;
        }

        return $location.'?'.http_build_query(['table_key' => $table->public_key], '', '&', PHP_QUERY_RFC3986);
    }

    private function availableDefaultMenuLocation(Restaurant $restaurant, CarbonInterface $at): ?string
    {
        $menu = $restaurant->menus()->where('is_default', true)->where('enabled', true)->first();

        return $menu !== null && $this->availability->available($restaurant, $menu, $at)
            ? $this->menuLocation($restaurant, $menu)
            : null;
    }

    private function specificMenuLocation(Restaurant $restaurant, RestaurantQrCode $code, CarbonInterface $at): ?string
    {
        $menu = $code->menu()->where('restaurant_id', $restaurant->id)->where('enabled', true)->first();

        return $menu !== null && $this->availability->available($restaurant, $menu, $at)
            ? $this->menuLocation($restaurant, $menu)
            : null;
    }

    private function categoryLocation(Restaurant $restaurant, RestaurantQrCode $code, CarbonInterface $at): ?string
    {
        $category = $code->category()->where('restaurant_id', $restaurant->id)->where('enabled', true)
            ->whereHas('placedItems')->first();
        $menu = $category?->menu()->where('restaurant_id', $restaurant->id)->where('enabled', true)->first();
        if ($category === null || $menu === null) {
            return null;
        }

        $availability = $this->availability->availableFor($restaurant, [$menu, $category], $at);
        if (! ($availability[MenuAvailability::key($menu)] ?? false) || ! ($availability[MenuAvailability::key($category)] ?? false)) {
            return null;
        }

        return $this->menuLocation($restaurant, $menu).'#category-'.$category->id;
    }

    private function menuLocation(Restaurant $restaurant, ?Menu $menu = null): string
    {
        return $menu === null || $menu->is_default
            ? route('menu.show', ['slug' => $restaurant->slug], absolute: false)
            : route('menu.alternate', ['slug' => $restaurant->slug, 'menuSlug' => $menu->slug], absolute: false);
    }
}
