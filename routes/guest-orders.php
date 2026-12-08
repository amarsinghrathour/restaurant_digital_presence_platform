<?php

use App\Http\Controllers\GuestRestaurantOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:10,1,guest-order:')->group(function (): void {
    Route::post('/r/{slug}/orders', [GuestRestaurantOrderController::class, 'store'])
        ->name('guest-orders.store');
});

Route::get('/o/{requestToken}', [GuestRestaurantOrderController::class, 'confirmation'])
    ->where('requestToken', '[A-Za-z0-9]{64}')
    ->name('guest-orders.confirmation');
