<?php

namespace App\Http\Controllers;

use App\Domain\Availability\MenuAvailability;
use App\Domain\Themes\MenuTheme;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Restaurant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicMenuController extends Controller
{
    public function __construct(private readonly MenuAvailability $availability) {}

    public function default(string $slug): View
    {
        $restaurant = $this->publishedRestaurant($slug);

        return $this->render($restaurant, $restaurant->defaultMenu);
    }

    public function alternate(string $slug, string $menuSlug): View
    {
        $restaurant = $this->publishedRestaurant($slug);
        $menu = $restaurant->menus()->where('slug', $menuSlug)->where('enabled', true)->firstOrFail();

        return $this->render($restaurant, $menu);
    }

    public function media(string $slug, string $file): StreamedResponse
    {
        $restaurant = $this->publishedRestaurant($slug);
        $path = 'restaurants/'.$restaurant->id.'/'.$file;
        $now = now();
        $menuIds = $this->availableMenus($restaurant, $now)->modelKeys();
        $categories = $restaurant->categories()->whereIn('menu_id', $menuIds)->where('enabled', true)
            ->whereHas('placedItems', fn ($items) => $items->where('image', $path))->get();
        abort_if($this->availableCategories($restaurant, $categories, $now)->isEmpty(), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function render(Restaurant $restaurant, ?Menu $menu): View
    {
        $now = now();
        $menus = $this->availableMenus($restaurant, $now);
        $categories = new Collection;
        $menuAvailable = $menu !== null && $menus->contains($menu);
        if ($menuAvailable) {
            $candidates = $menu->categories()->where('enabled', true)->whereHas('placedItems')
                ->orderBy('position')->orderBy('id')->with('placedItems.variants')->get();
            $categories = $this->availableCategories($restaurant, $candidates, $now);
        }

        return view('menu', [
            'restaurant' => $restaurant,
            'theme' => MenuTheme::resolve($restaurant->theme_published),
            'menu' => $menu,
            'menus' => $menus,
            'menuAvailable' => $menuAvailable,
            'categories' => $categories,
        ]);
    }

    private function publishedRestaurant(string $slug): Restaurant
    {
        return Restaurant::where('slug', $slug)->whereNotNull('published_at')->firstOrFail();
    }

    private function availableMenus(Restaurant $restaurant, CarbonInterface $now): Collection
    {
        $menus = $restaurant->menus()->where('enabled', true)->orderBy('position')->orderBy('id')->get();
        $open = $this->availability->availableFor($restaurant, $menus, $now);

        return $menus->filter(fn (Menu $menu): bool => $open[MenuAvailability::key($menu)] ?? false);
    }

    private function availableCategories(Restaurant $restaurant, Collection $categories, CarbonInterface $now): Collection
    {
        $open = $this->availability->availableFor($restaurant, $categories, $now);

        return $categories->filter(fn (MenuCategory $category): bool => $open[MenuAvailability::key($category)] ?? false);
    }
}
