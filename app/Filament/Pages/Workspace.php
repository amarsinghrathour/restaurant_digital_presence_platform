<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Filament\Panel;

class Workspace extends Page
{
    protected static ?string $slug = '/';

    protected static ?string $title = 'Restaurant workspace';

    protected string $view = 'filament.workspace';

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'workspace';
    }

    public static function getNavigationUrl(): string
    {
        $restaurantSlug = request()->query('restaurant');

        if (! filled($restaurantSlug) && auth()->check()) {
            $restaurantSlug = auth()->user()->restaurants()->orderBy('name')->value('restaurants.slug');
        }

        return route(static::getRouteName(), filled($restaurantSlug) ? ['restaurant' => $restaurantSlug] : []);
    }

    protected function getViewData(): array
    {
        $memberships = auth()->user()->restaurants();
        $restaurants = $memberships->orderBy('name')->get();
        $restaurant = request()->filled('restaurant')
            ? $restaurants->firstWhere('slug', request()->string('restaurant')->toString())
            : $restaurants->first();
        abort_unless($restaurant, 404);
        $restaurant->load([
            'categories' => fn ($query) => $query->orderBy('position')->orderBy('id')->with('menu'),
            'menus' => fn ($query) => $query->orderBy('position')->orderBy('id'),
            'items' => fn ($query) => $query->orderBy('name')->orderBy('id'),
        ]);

        return compact('restaurants', 'restaurant');
    }
}
