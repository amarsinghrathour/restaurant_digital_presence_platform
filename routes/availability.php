<?php

use App\Http\Controllers\RestaurantAvailabilityController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('app/availability/{slug}')->controller(RestaurantAvailabilityController::class)->name('availability.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::patch('/timezone', 'timezone')->name('timezone');

    Route::prefix('/{type}/{subject}')->where(['type' => 'menu|category', 'subject' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/windows', 'store')->name('store');
        Route::delete('/windows/{window}', 'destroy')->where('window', '[0-9]{1,18}')->name('destroy');
    });
});
