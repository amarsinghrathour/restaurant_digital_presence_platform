<?php

use App\Http\Controllers\RestaurantPricingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('app/manage/{slug}/pricing')
    ->name('workspace.pricing.')->controller(RestaurantPricingController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/price', 'update')->name('update');
        Route::post('/variants', 'createVariant')->name('variants.create');
        Route::delete('/variants', 'archiveVariant')->name('variants.archive');
        Route::post('/bulk', 'bulk')->name('bulk');
        Route::post('/schedule', 'schedule')->name('schedule');
        Route::delete('/schedule/{schedule}', 'cancelSchedule')
            ->where('schedule', '[1-9][0-9]{0,17}')->name('schedule.cancel');
    });
