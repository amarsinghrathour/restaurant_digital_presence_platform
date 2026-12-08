<?php

use App\Http\Controllers\GuestRestaurantOrderController;
use App\Http\Controllers\RestaurantOrderWorkflowController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:10,1,guest-order:')->group(function (): void {
    Route::post('/r/{slug}/orders', [GuestRestaurantOrderController::class, 'store'])
        ->name('guest-orders.store');
});

Route::get('/o/{requestToken}', [GuestRestaurantOrderController::class, 'confirmation'])
    ->where('requestToken', '[A-Za-z0-9]{64}')
    ->name('guest-orders.confirmation');

Route::get('/o/{requestToken}/status', [RestaurantOrderWorkflowController::class, 'guestStatus'])
    ->where('requestToken', '[A-Za-z0-9]{64}')
    ->middleware('throttle:120,1,guest-order-status:')
    ->name('guest-orders.status');

Route::middleware('auth:web')->prefix('app/manage/{slug}/orders')->name('restaurant-orders.')
    ->controller(RestaurantOrderWorkflowController::class)->group(function (): void {
        Route::get('/kitchen', 'kitchen')->name('kitchen');
        Route::get('/kitchen/poll', 'kitchenPoll')->middleware('throttle:120,1,kitchen-poll:')->name('kitchen.poll');
        Route::post('/{order}/lines/{line}/status', 'updateLineStatus')
            ->where(['order' => '[0-9]{1,18}', 'line' => '[0-9]{1,18}'])
            ->middleware('throttle:60,1,kitchen-status:')->name('lines.status');
    });
