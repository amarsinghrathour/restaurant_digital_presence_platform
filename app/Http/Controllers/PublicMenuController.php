<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\PublicMenuVisibility;
use App\Domain\Restaurants\PublicRestaurantSite;
use App\Domain\Restaurants\RestaurantDesignSamples;
use App\Domain\Themes\MenuTheme;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\RestaurantOrder;
use App\Models\RestaurantSiteImage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicMenuController extends Controller
{
    public const FOOD_TYPES = [
        'vegetarian' => 'Vegetarian',
        'non_vegetarian' => 'Non-vegetarian',
        'vegan' => 'Vegan',
    ];

    public function __construct(
        private readonly PublicMenuVisibility $visibility,
        private readonly PublicRestaurantSite $site,
        private readonly RestaurantDesignSamples $samples,
    ) {}

    public function default(Request $request, string $slug): View
    {
        $restaurant = $this->site->restaurant($slug);

        return $this->render($request, $restaurant, $restaurant->defaultMenu);
    }

    public function alternate(Request $request, string $slug, string $menuSlug): View
    {
        $restaurant = $this->site->restaurant($slug);
        $menu = $restaurant->menus()->where('slug', $menuSlug)->where('enabled', true)->firstOrFail();

        return $this->render($request, $restaurant, $menu);
    }

    public function dish(Request $request, string $slug, string $publicId): View
    {
        $restaurant = $this->site->restaurant($slug);
        $visible = $this->visibility->categoryIds($restaurant);
        $dish = $restaurant->items()->where('public_id', $publicId)
            ->whereHas('placedCategories', fn ($query) => $query->whereIn('menu_categories.id', $visible))
            ->with(['variants', 'placedCategories' => fn ($query) => $query->whereIn('menu_categories.id', $visible)->with('menu')])
            ->firstOrFail();
        $category = $dish->placedCategories->firstWhere('id', $dish->menu_category_id) ?? $dish->placedCategories->first();
        $menuUrl = $this->menuUrl($restaurant, $category?->menu);
        $tableKey = null;
        $tableInput = $request->query('table_key');
        if ($restaurant->serviceFeatureEnabled('table_management') && is_string($tableInput) && Str::isUlid($tableInput)) {
            $tableKey = $restaurant->tables()->where('public_key', strtoupper($tableInput))->where('active', true)->value('public_key');
        }
        if ($tableKey !== null) {
            $menuUrl .= '?'.http_build_query(['table_key' => $tableKey], '', '&', PHP_QUERY_RFC3986);
        }
        $canonical = $this->site->canonical('menu.dish', [$restaurant->slug, $dish->public_id]);

        $theme = MenuTheme::resolve($restaurant->theme_published);
        $description = $theme['show_descriptions'] ? $dish->description : null;

        return view('dish', $this->site->viewData($restaurant, 'menu', $canonical, $dish->name.' · '.$restaurant->name, $description) + [
            'dish' => $dish,
            'menuUrl' => $menuUrl,
            'foodTypes' => self::FOOD_TYPES,
            'dishImages' => RestaurantSiteImage::forRestaurant($restaurant)
                ->where('kind', 'dish')->where('menu_item_id', $dish->id)->orderBy('position')->orderBy('id')->get(),
        ]);
    }

    public function renderPreview(Request $request, Restaurant $restaurant, array $configuration): View
    {
        abort_unless($request->user('web')?->restaurantRole($restaurant)?->canEditAppearance(), 403);
        if (array_key_exists('description', $configuration)) {
            $restaurant->description = $configuration['description'];
        }

        return $this->render($request, $restaurant, $restaurant->defaultMenu, $configuration);
    }

    public function previewLegacyImage(Request $request, string $slug, string $file): StreamedResponse
    {
        $restaurant = $request->user('web')->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user('web')->restaurantRole($restaurant)?->canEditAppearance(), 403);
        $path = 'restaurants/'.$restaurant->id.'/'.$file;
        abort_unless($restaurant->items()->where('image', $path)->exists(), 404);

        return $this->legacyImage($path);
    }

    public function media(string $slug, string $file): StreamedResponse
    {
        $restaurant = $this->site->restaurant($slug);
        $path = 'restaurants/'.$restaurant->id.'/'.$file;
        $visible = $this->visibility->categoryIds($restaurant);
        abort_unless($restaurant->items()->where('image', $path)->whereHas(
            'placedCategories',
            fn ($query) => $query->whereIn('menu_categories.id', $visible),
        )->exists(), 404);

        return $this->legacyImage($path);
    }

    private function legacyImage(string $path): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function render(Request $request, Restaurant $restaurant, ?Menu $menu, ?array $previewTheme = null): View
    {
        $now = now();
        $menus = $this->visibility->menus($restaurant, $now);
        $categories = new Collection;
        $menuAvailable = $menu !== null && $menus->contains($menu);
        $theme = MenuTheme::resolve($previewTheme ?? $restaurant->theme_published);
        $input = $request->query('q');
        $query = is_string($input) ? Str::limit(trim($input), 100, '') : '';
        $filter = $request->query('food');
        $food = $theme['show_labels'] && is_string($filter) && isset(self::FOOD_TYPES[$filter]) ? $filter : '';
        $tableManagementEnabled = $restaurant->serviceFeatureEnabled('table_management');
        $tableInput = $request->query('table_key');
        $table = $tableManagementEnabled && is_string($tableInput) && Str::isUlid($tableInput)
            ? $restaurant->tables()->where('public_key', strtoupper($tableInput))->where('active', true)->first()
            : null;
        if ($tableManagementEnabled && $table === null && is_string($request->query('table'))) {
            $legacyTableName = Str::limit(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $request->query('table')) ?? ''), 80, '');
            $table = $legacyTableName === '' ? null : $restaurant->tables()
                ->where('name', $legacyTableName)->where('active', true)->first();
        }
        $tableKey = $table?->public_key;
        $tableLabel = $table?->name ?? '';
        $guestOrderingEnabled = $restaurant->serviceFeatureEnabled('guest_ordering');
        $appendOrderTokenInput = $request->query('order_token');
        $appendOrderToken = null;
        if (is_string($appendOrderTokenInput) && $appendOrderTokenInput !== '') {
            abort_unless(preg_match('/\A[A-Za-z0-9]{64}\z/', $appendOrderTokenInput) === 1, 404);
            $appendOrder = RestaurantOrder::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('request_token_hash', hash('sha256', $appendOrderTokenInput))
                ->firstOrFail();
            abort_unless($table !== null && $appendOrder->restaurant_table_id === $table->id, 404);
            abort_unless($appendOrder->bill_requested_at === null && $appendOrder->payment_status !== 'paid', 409, 'This order is closed to additional items.');
            abort_unless($guestOrderingEnabled, 404);
            $appendOrderToken = $appendOrderTokenInput;
        }
        $activeTables = $guestOrderingEnabled
            ? $restaurant->tables()->where('active', true)->orderBy('position')->orderBy('id')->get()
            : new Collection;
        $requiresTableSelection = $guestOrderingEnabled && $table === null;
        if ($menuAvailable) {
            $candidates = $menu->categories()->where('enabled', true)->whereHas('placedItems')
                ->orderBy('position')->orderBy('id')->with('placedItems.variants')->get();
            $categories = $this->visibility->categories($restaurant, $candidates, $now);
            $categories = $this->filterDishes($categories, $query, $food, $theme['show_descriptions'], $theme['show_labels']);
        }

        $usesDesignSamples = $previewTheme !== null || $restaurant->slug === 'tableleaf-demo';
        if ($usesDesignSamples && $categories->isEmpty() && ($menuAvailable || $previewTheme !== null || $restaurant->slug === 'tableleaf-demo')) {
            $categories = $this->samples->categories($restaurant);
            $menuAvailable = true;
        }

        $canPlaceGuestOrder = $guestOrderingEnabled && $table !== null && $menuAvailable && $previewTheme === null;
        $isAppendingOrder = $canPlaceGuestOrder && $appendOrderToken !== null;
        $requestToken = $canPlaceGuestOrder && ! $isAppendingOrder ? Str::random(64) : null;
        $submissionToken = $isAppendingOrder ? Str::random(64) : null;

        $categoryIds = $categories->modelKeys();
        $dishIds = $categories->flatMap->placedItems->pluck('id')->unique()->values()->all();
        $images = RestaurantSiteImage::forRestaurant($restaurant)
            ->where(fn ($query) => $query->whereIn('menu_category_id', $categoryIds)->orWhereIn('menu_item_id', $dishIds))
            ->orderBy('position')->orderBy('id')->get();

        $canonical = $menu !== null && ! $menu->is_default
            ? $this->site->canonical('menu.alternate', [$restaurant->slug, $menu->slug])
            : $this->site->canonical('menu.show', [$restaurant->slug]);

        $siteData = $this->site->viewData($restaurant, 'menu', $canonical, ($menu?->name ?? 'Menu').' · '.$restaurant->name);
        if ($usesDesignSamples) {
            $siteData['demoImageUrl'] = fn (string $kind, $record): string => $kind === 'category'
                ? $this->samples->categoryImageUrl($record)
                : $this->samples->dishImageUrl($record);
            $siteData['demoContentPreview'] = $previewTheme !== null;
        }
        if ($previewTheme !== null) {
            $siteData['theme'] = $theme;
            $siteData['isPreview'] = true;
            $siteData['siteImageUrl'] = fn (RestaurantSiteImage $image): string => route('site.media.preview', [$restaurant->slug, $image->key]);
            $siteData['legacyImageUrl'] = fn (string $path): string => route('theme-studio.legacy-media', [$restaurant->slug, basename($path)]);
        }

        return view('menu', $siteData + [
            'menu' => $menu,
            'menuUrl' => $this->menuUrl($restaurant, $menu),
            'menus' => $menus,
            'menuAvailable' => $menuAvailable,
            'categories' => $categories,
            'categoryImages' => $images->where('kind', 'category')->groupBy('menu_category_id'),
            'dishImages' => $images->where('kind', 'dish')->groupBy('menu_item_id'),
            'query' => $query,
            'food' => $food,
            'tableLabel' => $tableLabel,
            'tableKey' => $tableKey,
            'guestOrderingEnabled' => $guestOrderingEnabled,
            'canPlaceGuestOrder' => $canPlaceGuestOrder,
            'requestToken' => $requestToken,
            'appendOrderToken' => $appendOrderToken,
            'isAppendingOrder' => $isAppendingOrder,
            'submissionToken' => $submissionToken,
            'activeTables' => $activeTables,
            'requiresTableSelection' => $requiresTableSelection,
            'foodTypes' => self::FOOD_TYPES,
        ]);
    }

    /** @param Collection<int, MenuCategory> $categories
     *  @return Collection<int, MenuCategory> */
    private function filterDishes(Collection $categories, string $query, string $food, bool $showDescriptions, bool $showLabels): Collection
    {
        if ($query === '' && $food === '') {
            return $categories;
        }

        foreach ($categories as $category) {
            $category->setRelation('placedItems', $category->placedItems->filter(function (MenuItem $item) use ($query, $food, $showDescriptions, $showLabels): bool {
                $searchable = implode(' ', [
                    $item->name,
                    $showDescriptions ? $item->description : null,
                    ...($showLabels ? $item->dietary_labels ?? [] : []),
                    ...($item->allergens ?? []),
                ]);

                $matchesFood = $food === '' || $item->food_type === $food
                    || ($food === 'vegetarian' && $item->food_type === 'vegan');

                return $matchesFood && ($query === '' || Str::contains($searchable, $query, ignoreCase: true));
            }));
        }

        return $categories->filter(fn (MenuCategory $category): bool => $category->placedItems->isNotEmpty());
    }

    private function menuUrl(Restaurant $restaurant, ?Menu $menu): string
    {
        return $menu !== null && ! $menu->is_default
            ? $this->site->publicUrl('menu.alternate', [$restaurant->slug, $menu->slug])
            : $this->site->publicUrl('menu.show', [$restaurant->slug]);
    }
}
