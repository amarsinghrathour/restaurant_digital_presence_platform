<?php

namespace App\Http\Controllers;

use App\Domain\Themes\MenuTheme;
use App\Models\Restaurant;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class RestaurantWorkspaceController extends Controller
{
    public function category(Request $request, string $slug, ?int $category = null): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $record = $category === null ? null : $restaurant->categories()->findOrFail($category);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'position' => 'required|integer|min:0|max:100000',
            'enabled' => 'required|boolean',
        ]);

        $record ? $record->update($data) : $restaurant->categories()->create($data);

        return $this->back($restaurant, 'Category saved.');
    }

    public function item(Request $request, string $slug, ?int $item = null): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $record = $item === null ? null : $restaurant->items()->findOrFail($item);
        $data = $request->validate([
            'menu_category_id' => ['required', 'integer', Rule::exists('menu_categories', 'id')
                ->where('restaurant_id', $restaurant->id)->whereNull('deleted_at')],
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:1000',
            'price' => ['required', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/'],
            'available' => 'required|boolean',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096|dimensions:max_width=4000,max_height=4000',
        ]);
        [$whole, $fraction] = array_pad(explode('.', $data['price'], 2), 2, '');
        $data['price_minor'] = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        unset($data['price'], $data['image']);

        $previousImage = $record?->image;
        $newImage = $request->file('image')?->store('restaurants/'.$restaurant->id, 'local');
        abort_if($newImage === false, 503, 'Image storage is temporarily unavailable.');

        if ($newImage !== null) {
            $data['image'] = $newImage;
        }
        try {
            $record ? $record->update($data) : $restaurant->items()->create($data);
        } catch (\Throwable $exception) {
            if ($newImage !== null) {
                Storage::disk('local')->delete($newImage);
            }
            throw $exception;
        }
        if ($newImage !== null && $previousImage !== null) {
            Storage::disk('local')->delete($previousImage);
        }

        return $this->back($restaurant, 'Dish saved.');
    }

    public function archiveItem(Request $request, string $slug, int $item): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $restaurant->items()->findOrFail($item)->delete();

        return $this->back($restaurant, 'Dish archived.');
    }

    public function theme(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $data = $request->validate([
            'description' => 'nullable|string|max:1000',
            'preset' => ['required', Rule::in(array_keys(MenuTheme::PRESETS))],
            'layout' => 'required|in:grid,list',
            'accent' => ['nullable', 'regex:/^#[a-fA-F0-9]{6}$/'],
            'action' => 'required|in:draft,publish',
        ]);
        $theme = ['version' => 1] + array_intersect_key($data, array_flip(['preset', 'layout', 'accent']));
        $changes = ['theme_draft' => $theme + ['description' => $data['description'] ?? null]];
        if ($data['action'] === 'publish') {
            $changes += ['theme_published' => $theme, 'description' => $data['description'] ?? null, 'published_at' => now()];
        }
        $restaurant->update($changes);

        return $this->back($restaurant, $data['action'] === 'publish' ? 'Menu published.' : 'Theme draft saved.');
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

    private function restaurant(Request $request, string $slug): Restaurant
    {
        return $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
    }

    private function back(Restaurant $restaurant, string $message): RedirectResponse
    {
        return redirect()->route('filament.restaurant.pages.workspace', ['restaurant' => $restaurant->slug])
            ->with('status', $message);
    }
}
