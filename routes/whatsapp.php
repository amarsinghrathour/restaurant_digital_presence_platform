<?php

use App\Http\Controllers\RestaurantWhatsAppController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')
    ->prefix('app/manage/{slug}/whatsapp')
    ->name('whatsapp.settings.')
    ->controller(RestaurantWhatsAppController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/connect', 'start')->name('start');
        Route::post('/connect/complete', 'complete')->name('complete');
        Route::delete('/', 'disconnect')->name('disconnect');
    });
