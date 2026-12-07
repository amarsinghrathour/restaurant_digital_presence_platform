<?php

namespace App\Http\Controllers;

use App\Domain\Plans\EnforceRestaurantPlanLimit;
use App\Domain\Pricing\UpdateRestaurantPrices;
use App\Domain\Restaurants\ManageRestaurantCatalog;
use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Domain\Restaurants\StoreRestaurantSiteImage;
use App\Models\Restaurant;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class RestaurantWorkspaceController extends Controller
{
    private const PRICE_PATTERN = 'regex:/^\d{1,7}(?:\.\d{1,2})?$/';

    public function category(Request $request, string $slug, ?int $category = null): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        abort_unless($request->user()->restaurantRole($restaurant)?->canEditMenu(), 403);
        $record = $category === null ? null : $restaurant->categories()->findOrFail($category);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'description' => 'sometimes|nullable|string|max:1000',
            'menu_id' => ['sometimes', 'required', 'integer', Rule::exists('menus', 'id')->where('restaurant_id', $restaurant->id)],
            'position' => 'required|integer|min:0|max:100000',
            'enabled' => 'required|boolean',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:max_width=6000,max_height=6000',
            'remove_image' => 'sometimes|boolean',
        ]);
        $image = $data['image'] ?? null;
        $removeImage = (bool) ($data['remove_image'] ?? false);
        unset($data['image'], $data['remove_image']);
        if ($record === null) {
            $record = $restaurant->categories()->create($data);
        } else {
            $record->update($data);
        }
        $imageManager = app(StoreRestaurantSiteImage::class);
        if ($removeImage) {
            $imageManager->deleteAttached($restaurant, 'category', $record->id);
        }
        if ($image !== null) {
            $imageManager->create($restaurant, $image, [
                'kind' => 'category', 'menu_category_id' => $record->id,
                'alt' => $record->name, 'position' => 0,
            ]);
        }

        return $this->catalogBack($request, $restaurant, 'overview', 'Category saved.');
    }

    public function archiveCategory(Request $request, string $slug, int $category): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        abort_unless($request->user()->restaurantRole($restaurant)?->canEditMenu(), 403);
        $record = $restaurant->categories()->findOrFail($category);
        $record->delete();
        app(StoreRestaurantSiteImage::class)->deleteAttached($restaurant, 'category', $record->id);

        return $this->catalogBack($request, $restaurant, 'overview', 'Category archived.');
    }

    public function item(Request $request, string $slug, ?int $item = null): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $role = $request->user()->restaurantRole($restaurant);
        $canEditMenu = $role?->canEditMenu();
        $canSetPrice = $item === null ? $canEditMenu : $role?->canEditPrices();
        abort_unless($canEditMenu || $canSetPrice, 403);

        $record = $item === null ? null : $restaurant->items()->findOrFail($item);

        if (! $canEditMenu) {
            $data = $request->validate(['price' => ['required', self::PRICE_PATTERN]]);
            app(UpdateRestaurantPrices::class)->updateBase($restaurant, $request->user(), $record->getKey(), $this->parsePrice($data['price']));

            return $this->catalogBack($request, $restaurant, 'overview', 'Price saved.');
        }
        $data = $request->validate([
            'menu_category_id' => ['required', 'integer', Rule::exists('menu_categories', 'id')
                ->where('restaurant_id', $restaurant->id)->whereNull('deleted_at')],
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:1000',
            'price' => $canSetPrice ? ['required', self::PRICE_PATTERN] : 'missing',
            'available' => 'required|boolean',
            'food_type' => 'sometimes|nullable|in:vegetarian,non_vegetarian,vegan',
            'preparation_minutes' => 'sometimes|nullable|integer|min:1|max:1440',
            'bestseller' => 'sometimes|boolean',
            'featured' => 'sometimes|boolean',
            'allergens' => 'sometimes|nullable|string|max:400',
            'dietary_labels' => 'sometimes|nullable|string|max:400',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096|dimensions:max_width=4000,max_height=4000',
            'site_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:max_width=6000,max_height=6000',
            'remove_site_image' => 'sometimes|boolean',
            'remove_image' => 'sometimes|boolean',
        ]);
        $siteImage = $data['site_image'] ?? null;
        $removeSiteImage = (bool) ($data['remove_site_image'] ?? false);
        $removeLegacyImage = (bool) ($data['remove_image'] ?? false);
        $priceMinor = $canSetPrice ? $this->parsePrice($data['price']) : null;
        unset($data['price'], $data['image'], $data['site_image'], $data['remove_site_image'], $data['remove_image']);
        if ($removeLegacyImage || $removeSiteImage || $siteImage !== null) {
            $data['image'] = null;
        }
        foreach (['allergens', 'dietary_labels'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = array_values(array_unique(array_filter(array_map('trim', explode(',', $data[$field] ?? '')))));
            }
        }

        $newImage = $request->file('image')?->store('restaurants/'.$restaurant->id, 'local');
        abort_if($newImage === false, 503, 'Image storage is temporarily unavailable.');
        if ($newImage !== null) {
            $data['image'] = $newImage;
        }

        try {
            $previousImage = DB::transaction(function () use ($restaurant, $request, $data, $priceMinor, &$record, $newImage, $siteImage, $removeLegacyImage, $removeSiteImage): ?string {
                $prices = app(UpdateRestaurantPrices::class);
                if ($record === null) {
                    $current = $restaurant->newQuery()->lockForUpdate()->findOrFail($restaurant->id);
                    abort_unless($request->user()->restaurantRole($current)?->canEditMenu(), 403);
                    app(EnforceRestaurantPlanLimit::class)->ensureAvailable($current, 'dishes');
                    $created = $current->items()->create($data + ['price_minor' => $priceMinor]);
                    $prices->recordInitialBase($restaurant, $request->user(), $created);
                    $record = $created;

                    return null;
                }

                $locked = $restaurant->items()->lockForUpdate()->findOrFail($record->id);
                $previousImage = $locked->image;
                $previousCategory = $locked->menu_category_id;
                $previousAvailability = $locked->available;
                $locked->update($data);
                app(ManageRestaurantCatalog::class)->syncPrimaryPlacement($locked, $previousCategory);
                if ($priceMinor !== null) {
                    $prices->updateBase($restaurant, $request->user(), $locked->id, $priceMinor);
                }
                if ($previousAvailability !== $locked->available) {
                    app(RecordRestaurantAudit::class)($restaurant, $request->user(), 'dish.availability_changed', [
                        'dish_id' => $locked->id,
                        'available' => $locked->available,
                    ]);
                }

                return $newImage !== null || $removeLegacyImage || $removeSiteImage || $siteImage !== null ? $previousImage : null;
            });
        } catch (\Throwable $exception) {
            if ($newImage !== null) {
                Storage::disk('local')->delete($newImage);
            }
            throw $exception;
        }
        if ($previousImage !== null) {
            Storage::disk('local')->delete($previousImage);
        }
        if ($removeSiteImage) {
            app(StoreRestaurantSiteImage::class)->deleteAttached($restaurant, 'dish', $record->id);
        }
        if ($siteImage !== null) {
            app(StoreRestaurantSiteImage::class)->create($restaurant, $siteImage, [
                'kind' => 'dish', 'menu_item_id' => $record->id,
                'alt' => $record->name, 'position' => 0, 'replace_existing' => true,
            ]);
        }

        return $this->catalogBack($request, $restaurant, 'overview', 'Dish saved.');
    }

    public function archiveItem(Request $request, string $slug, int $item): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        abort_unless($request->user()->restaurantRole($restaurant)?->canEditMenu(), 403);
        $record = $restaurant->items()->findOrFail($item);
        $legacyImage = $record->image;
        $record->delete();
        app(StoreRestaurantSiteImage::class)->deleteAttached($restaurant, 'dish', $record->id);
        if ($legacyImage !== null) {
            Storage::disk('local')->delete($legacyImage);
        }

        return $this->catalogBack($request, $restaurant, 'overview', 'Dish archived.');
    }

    public function qr(Request $request, string $slug): Response
    {
        $restaurant = $this->restaurant($request, $slug);
        $url = rtrim(config('app.url'), '/').route('menu.qr', ['key' => $restaurant->qr_key], absolute: false);
        $result = (new SvgWriter)->write(new QrCode(data: $url, size: 480, margin: 30));

        return response($result->getString(), 200, [
            'Content-Type' => $result->getMimeType(),
            'Content-Disposition' => 'attachment; filename="'.$restaurant->slug.'-menu.svg"',
        ]);
    }

    private function parsePrice(string $price): int
    {
        [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private function restaurant(Request $request, string $slug): Restaurant
    {
        return $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
    }

    private function catalogBack(Request $request, Restaurant $restaurant, string $fallback, string $message): RedirectResponse
    {
        $section = $request->input('return_to', $fallback);
        $route = match ($section) {
            'menus', 'catalog' => 'workspace.catalog.index',
            'categories' => 'workspace.catalog.categories',
            'dishes' => 'workspace.catalog.dishes',
            'pricing' => 'workspace.pricing.index',
            'overview' => 'workspace.overview',
            default => match ($fallback) {
                'categories' => 'workspace.catalog.categories',
                'dishes' => 'workspace.catalog.dishes',
                'pricing' => 'workspace.pricing.index',
                default => 'workspace.overview',
            },
        };

        $routeParameters = $route === 'workspace.overview'
            ? ['restaurant' => $restaurant->slug]
            : ['slug' => $restaurant->slug];

        return redirect()->route($route, $routeParameters)->with('status', $message);
    }
}
