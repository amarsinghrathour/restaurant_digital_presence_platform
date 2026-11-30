<?php

namespace App\Filament\Pages;

use App\Domain\Themes\MenuTheme;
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

        return compact('restaurants', 'restaurant') + ['presets' => MenuTheme::PRESETS];
    }
}
