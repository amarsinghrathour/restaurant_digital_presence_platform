<?php

use App\Domain\Restaurants\RecordQrScan;
use App\Domain\Restaurants\ResolveRestaurantQrCode;
use App\Domain\Restaurants\RestaurantDomainPublicRouter;
use App\Http\Controllers\CustomRestaurantPublicController;
use App\Http\Controllers\PlatformAdminController;
use App\Http\Controllers\PublicMenuController;
use App\Http\Controllers\QrAnalyticsController;
use App\Http\Controllers\RestaurantWorkspaceController;
use App\Http\Controllers\WorkspaceOverviewController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request, RestaurantDomainPublicRouter $domains, CustomRestaurantPublicController $customSite) {
    if (! $domains->isPlatformHost($request->getHost()) && $domains->findForRequest($request) !== null) {
        return $customSite->home($request);
    }

    return view('home');
})->name('home');

require __DIR__.'/registration.php';
require __DIR__.'/identity.php';
require __DIR__.'/catalog.php';
require __DIR__.'/availability.php';
require __DIR__.'/pricing.php';
require __DIR__.'/website.php';
require __DIR__.'/site-media.php';
require __DIR__.'/public-site.php';
require __DIR__.'/theme-studio.php';
require __DIR__.'/qr-codes.php';
require __DIR__.'/qr-print.php';
require __DIR__.'/custom-domains.php';
require __DIR__.'/support.php';
require __DIR__.'/plan-changes.php';
require __DIR__.'/service-features.php';
require __DIR__.'/restaurant-tables.php';
require __DIR__.'/guest-orders.php';
require __DIR__.'/restaurant-receipt-settings.php';
require __DIR__.'/whatsapp.php';
require __DIR__.'/whatsapp-handoffs.php';

Route::get('/app', WorkspaceOverviewController::class)->middleware('auth:web')->name('workspace.overview');

Route::middleware('auth:platform')->prefix('platform')->name('platform.admin.')->controller(PlatformAdminController::class)->group(function (): void {
    Route::get('/', 'restaurants')->name('restaurants');
    Route::post('/restaurants', 'onboardRestaurant')->name('restaurants.store');
    Route::get('/plans', 'plans')->name('plans');
    Route::post('/plans', 'savePlan')->name('plans.save');
    Route::post('/plans/assign', 'assignPlan')->name('plans.assign');
});

Route::middleware('auth:web')->prefix('app/manage/{slug}')->controller(RestaurantWorkspaceController::class)->group(function () {
    Route::post('categories/{category?}', 'category')->where('category', '[0-9]{1,18}')->name('workspace.category');
    Route::delete('categories/{category}', 'archiveCategory')->where('category', '[0-9]{1,18}')->name('workspace.archive-category');
    Route::post('dishes/{item?}', 'item')->where('item', '[0-9]{1,18}')->name('workspace.item');
    Route::delete('dishes/{item}', 'archiveItem')->where('item', '[0-9]{1,18}')->name('workspace.archive');
    Route::get('qr.svg', 'qr')->name('workspace.qr');
});

Route::middleware('throttle:120,1,public-menu:')->group(function () {
    Route::get('/r/{slug}/menu', [PublicMenuController::class, 'default'])
        ->name('menu.show');
    Route::get('/r/{slug}/menus/{menuSlug}', [PublicMenuController::class, 'alternate'])
        ->name('menu.alternate');
    Route::get('/r/{slug}/dish/{publicId}', [PublicMenuController::class, 'dish'])
        ->whereUlid('publicId')->name('menu.dish');

});

Route::get('/q/{key}', function (
    Request $request,
    string $key,
    ResolveRestaurantQrCode $resolver,
    RestaurantDomainPublicRouter $domains,
) {
    $resolved = $resolver->resolve($key);
    abort_if($resolved === null, 404);

    $domain = $domains->isPlatformHost($request->getHost()) ? null : $domains->findForRequest($request);
    if ($domain !== null) {
        $domainRestaurant = $domains->restaurantForRequest($request);
        abort_unless($domainRestaurant->is($resolved['restaurant']), 404);
        $location = $domains->relativeLocationFor($resolved['restaurant'], $resolved['location']);
    } else {
        $location = $resolved['location'];
    }

    try {
        app(RecordQrScan::class)($request, $resolved['restaurant'], $resolved['code']);
    } catch (Throwable $exception) {
        logger()->warning('QR scan analytics recording failed.', ['exception_type' => $exception::class]);
    }

    return redirect($location)->header('Cache-Control', 'no-store');
})->middleware('throttle:120,1,public-qr:')->name('menu.qr');

Route::get('/app/qr-analytics/{slug}', [QrAnalyticsController::class, 'index'])
    ->middleware(['auth:web', 'throttle:60,1,qr-analytics:'])->name('qr-analytics.index');

Route::get('/r/{slug}/media/{file}', [PublicMenuController::class, 'media'])
    ->where('file', '[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)')
    ->middleware('throttle:600,1,public-media:')->name('menu.media');

Route::get('/app/theme-studio/{slug}/legacy-media/{file}', [PublicMenuController::class, 'previewLegacyImage'])
    ->where('file', '[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)')
    ->middleware('auth:web')->name('theme-studio.legacy-media');
