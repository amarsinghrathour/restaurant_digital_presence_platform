<?php

use App\Domain\Restaurants\RestaurantPageType;
use App\Http\Controllers\PublicRestaurantSiteController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:120,1,public-site:')->prefix('r/{slug}')->name('site.')
    ->controller(PublicRestaurantSiteController::class)->group(function () {
        Route::get('/', 'home')->name('home');
        Route::get('/sitemap.xml', 'sitemap')->name('sitemap');
        Route::get('/{type}', 'page')->whereIn('type', array_column(RestaurantPageType::cases(), 'value'))->name('page');
    });
