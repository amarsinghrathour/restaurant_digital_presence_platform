<?php

use App\Http\Controllers\RestaurantReceiptSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:web', 'throttle:60,1,receipt-settings:'])
    ->prefix('app/manage/{slug}/receipt-settings')
    ->name('workspace.receipt-settings.')
    ->controller(RestaurantReceiptSettingsController::class)
    ->group(function (): void {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
    });
