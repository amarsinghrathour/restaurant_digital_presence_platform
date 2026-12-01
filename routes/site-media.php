<?php

use App\Http\Controllers\PublicSiteMediaController;
use App\Http\Controllers\RestaurantSiteMediaController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('app/website-media/{slug}')->controller(RestaurantSiteMediaController::class)
    ->name('site.media.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:24,1,site-media-upload:')->name('store');
        Route::get('/{key}', 'preview')->whereUlid('key')->name('preview');
        Route::patch('/{key}', 'update')->whereUlid('key')->name('update');
        Route::delete('/{key}', 'destroy')->whereUlid('key')->name('destroy');
    });

Route::get('/r/{slug}/site-media/{key}', [PublicSiteMediaController::class, 'show'])
    ->whereUlid('key')->middleware('throttle:600,1,public-site-media:')->name('site.media.show');
