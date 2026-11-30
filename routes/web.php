<?php

use App\Domain\Themes\MenuTheme;
use App\Http\Controllers\RestaurantWorkspaceController;
use App\Models\Restaurant;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::view('/', 'home')->name('home');

require __DIR__.'/registration.php';
require __DIR__.'/identity.php';

Route::middleware('auth:web')->prefix('app/manage/{slug}')->controller(RestaurantWorkspaceController::class)->group(function () {
    Route::post('categories/{category?}', 'category')->where('category', '[0-9]{1,18}')->name('workspace.category');
    Route::post('dishes/{item?}', 'item')->where('item', '[0-9]{1,18}')->name('workspace.item');
    Route::delete('dishes/{item}', 'archiveItem')->where('item', '[0-9]{1,18}')->name('workspace.archive');
    Route::post('theme', 'theme')->name('workspace.theme');
    Route::get('qr.svg', 'qr')->name('workspace.qr');
});

Route::middleware('throttle:120,1')->group(function () {
    Route::get('/r/{slug}/{page?}', function (string $slug, string $page = 'menu') {
        $restaurant = Restaurant::where('slug', $slug)->whereNotNull('published_at')->firstOrFail();
        $categories = $restaurant->categories()->where('enabled', true)->whereHas('items')
            ->orderBy('position')->orderBy('id')->with('items')->get();

        return view('menu', [
            'restaurant' => $restaurant,
            'theme' => MenuTheme::resolve($restaurant->theme_published),
            'categories' => $categories,
        ]);
    })->whereIn('page', ['menu'])->name('menu.show');

    Route::get('/r/{slug}/media/{file}', function (string $slug, string $file) {
        $restaurant = Restaurant::where('slug', $slug)->whereNotNull('published_at')->firstOrFail();
        $path = 'restaurants/'.$restaurant->id.'/'.$file;
        abort_unless($restaurant->items()->where('image', $path)->whereIn(
            'menu_category_id',
            $restaurant->categories()->where('enabled', true)->select('id'),
        )->exists(), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->where('file', '[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)')->name('menu.media');

    Route::get('/q/{key}', function (string $key) {
        $restaurant = Restaurant::where('qr_key', $key)->whereNotNull('published_at')->firstOrFail();

        return redirect()->route('menu.show', ['slug' => $restaurant->slug, 'page' => 'menu'])
            ->header('Cache-Control', 'no-store');
    })->name('menu.qr');
});
