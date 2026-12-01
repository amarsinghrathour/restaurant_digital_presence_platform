<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\PublicMenuVisibility;
use App\Models\Restaurant;
use App\Models\RestaurantSiteImage;
use App\Models\RestaurantSitePage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicSiteMediaController extends Controller
{
    public function __construct(private readonly PublicMenuVisibility $menuVisibility) {}

    public function show(string $slug, string $key): StreamedResponse
    {
        $restaurant = Restaurant::where('slug', $slug)->whereNotNull('published_at')->firstOrFail();
        $image = RestaurantSiteImage::forRestaurant($restaurant)->where('key', $key)->firstOrFail();
        abort_unless($this->isVisible($restaurant, $image), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($image->path()), 404);

        return $disk->response($image->path(), headers: [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function isVisible(Restaurant $restaurant, RestaurantSiteImage $image): bool
    {
        return match ($image->kind) {
            'logo', 'cover' => true,
            'gallery' => RestaurantSitePage::where('restaurant_id', $restaurant->id)
                ->where('type', 'gallery')->where('enabled', true)->exists(),
            'category' => in_array($image->menu_category_id, $this->menuVisibility->categoryIds($restaurant), true),
            'dish' => $restaurant->items()->whereKey($image->menu_item_id)
                ->whereHas('placedCategories', fn ($categories) => $categories
                    ->whereIn('menu_categories.id', $this->menuVisibility->categoryIds($restaurant)))
                ->exists(),
            default => false,
        };
    }
}
