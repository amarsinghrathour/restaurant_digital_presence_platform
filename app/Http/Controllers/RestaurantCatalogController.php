<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\ManageRestaurantCatalog;
use App\Models\Restaurant;
use App\Models\RestaurantSiteImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RestaurantCatalogController extends Controller
{
    public function __construct(private readonly ManageRestaurantCatalog $catalog) {}

    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->restaurant($request, $slug);
        $menus = $restaurant->menus()->orderBy('position')->orderBy('id')->withCount('categories')->get();

        return view('filament.catalog', [
            'restaurant' => $restaurant,
            'menus' => $menus,
        ]);
    }

    public function categories(Request $request, string $slug): View
    {
        $restaurant = $this->restaurant($request, $slug);
        $menus = $restaurant->menus()->orderBy('position')->orderBy('id')
            ->with(['categories' => fn ($query) => $query->orderBy('position')->orderBy('id')->with('placedItems')])->get();

        return view('filament.categories', [
            'restaurant' => $restaurant,
            'menus' => $menus,
            'dishes' => $restaurant->items()->orderBy('name')->get(),
            'categoryImages' => RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'category')
                ->orderBy('position')->orderBy('id')->get()->keyBy('menu_category_id'),
        ]);
    }

    public function dishes(Request $request, string $slug): View
    {
        $restaurant = $this->restaurant($request, $slug);

        return view('filament.dishes', [
            'restaurant' => $restaurant->load(['categories' => fn ($query) => $query->orderBy('name')->with('menu')]),
            'dishes' => $restaurant->items()->with(['placedCategories.menu'])->orderBy('name')->get(),
            'role' => $request->user()->restaurantRole($restaurant),
            'dishImages' => RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'dish')
                ->orderBy('position')->orderBy('id')->get()->groupBy('menu_item_id')->map->first(),
        ]);
    }

    public function save(Request $request, string $slug, ?int $menu = null): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $record = $menu === null ? null : $restaurant->menus()->findOrFail($menu);
        $unique = Rule::unique('menus', 'slug')->where('restaurant_id', $restaurant->id);
        if ($record !== null) {
            $unique->ignore($record);
        }
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'slug' => ['required', 'alpha_dash:ascii', 'lowercase', 'max:100', $unique],
            'position' => 'required|integer|min:0|max:100000',
            'enabled' => 'required|boolean',
        ]);

        if ($record === null) {
            $this->catalog->createMenu($restaurant, $request->user(), $data);
        } else {
            $record->update($data);
        }

        return $this->back($restaurant, 'Menu saved.');
    }

    public function makeDefault(Request $request, string $slug, int $menu): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $this->catalog->makeDefault($restaurant, $restaurant->menus()->findOrFail($menu));

        return $this->back($restaurant, 'Default menu updated.');
    }

    public function place(Request $request, string $slug, int $category): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $placementCategory = $restaurant->categories()->findOrFail($category);
        $data = $request->validate([
            'dish' => 'required|integer',
            'position' => 'required|integer|min:0|max:100000',
        ]);
        $dish = $restaurant->items()->findOrFail($data['dish']);
        $this->catalog->placeItem($placementCategory, $dish, $data['position']);

        return redirect()->route('workspace.catalog.categories', $restaurant->slug)->with('status', 'Dish placement saved.');
    }

    public function remove(Request $request, string $slug, int $category, int $dish): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $this->catalog->removePlacement($restaurant->categories()->findOrFail($category), $restaurant->items()->findOrFail($dish));

        return redirect()->route('workspace.catalog.categories', $restaurant->slug)->with('status', 'Dish removed from this category.');
    }

    private function restaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canEditMenu(), 403);

        return $restaurant;
    }

    private function back(Restaurant $restaurant, string $message): RedirectResponse
    {
        return redirect()->route('workspace.catalog.index', $restaurant->slug)->with('status', $message);
    }
}
