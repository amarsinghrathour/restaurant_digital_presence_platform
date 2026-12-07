<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\StoreRestaurantSiteImage;
use App\Models\Restaurant;
use App\Models\RestaurantSiteImage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RestaurantSiteMediaController extends Controller
{
    public function __construct(private readonly StoreRestaurantSiteImage $images) {}

    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->restaurant($request, $slug);
        $images = RestaurantSiteImage::forRestaurant($restaurant)->whereIn('kind', ['logo', 'cover', 'gallery'])
            ->orderBy('position')->orderBy('id')->paginate(24);

        return view('website-media.index', compact('restaurant', 'images'));
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(RestaurantSiteImage::KINDS))],
            'image' => ['required', 'file', 'max:5120', 'mimetypes:image/jpeg,image/png,image/webp'],
            'alt' => ['nullable', 'string', 'max:180'],
            'position' => ['required', 'integer', 'between:0,9999'],
            'menu_category_id' => ['exclude_unless:kind,category', 'required', 'integer', 'min:1', 'max:999999999999999999'],
            'menu_item_id' => ['exclude_unless:kind,dish', 'required', 'integer', 'min:1', 'max:999999999999999999'],
        ]);

        $upload = $data['image'];
        unset($data['image']);
        $this->images->create($restaurant, $upload, $data);

        return redirect()->route('site.media.index', $restaurant->slug)->with('status', 'Image saved.');
    }

    public function preview(Request $request, string $slug, string $key): StreamedResponse
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        $image = RestaurantSiteImage::forRestaurant($restaurant)->where('key', $key)->firstOrFail();
        $canManage = in_array($image->kind, ['category', 'dish'], true)
            ? $request->user()->restaurantRole($restaurant)?->canEditMenu()
            : $request->user()->restaurantRole($restaurant)?->canEditAppearance();
        abort_unless($canManage, 403);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($image->path()), 404);

        return $disk->response($image->path(), headers: [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(Request $request, string $slug, string $key): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $image = RestaurantSiteImage::forRestaurant($restaurant)->where('key', $key)->firstOrFail();
        $image->update($request->validate([
            'alt' => ['present', 'nullable', 'string', 'max:180'],
            'position' => ['required', 'integer', 'between:0,9999'],
        ]));

        return redirect()->route('site.media.index', $restaurant->slug)->with('status', 'Image details saved.');
    }

    public function destroy(Request $request, string $slug, string $key): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $image = RestaurantSiteImage::forRestaurant($restaurant)->where('key', $key)->firstOrFail();
        $image->delete();
        Storage::disk('local')->delete($image->path());

        return redirect()->route('site.media.index', $restaurant->slug)->with('status', 'Image removed.');
    }

    private function restaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canEditAppearance(), 403);

        return $restaurant;
    }
}
