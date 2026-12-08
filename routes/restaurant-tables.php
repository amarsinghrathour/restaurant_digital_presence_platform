<?php

use App\Http\Controllers\RestaurantTableController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('app/manage/{slug}/tables')
    ->controller(RestaurantTableController::class)->name('restaurant-tables.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::patch('/{table}', 'update')->where('table', '[0-9]{1,18}')->name('update');
        Route::patch('/{table}/active', 'changeActive')->where('table', '[0-9]{1,18}')->name('active');
    });
