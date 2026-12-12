<?php

use App\Http\Controllers\GuestRestaurantOrderController;
use App\Http\Controllers\GuestRestaurantOrderPaymentController;
use App\Http\Controllers\RestaurantOrderPaymentController;
use App\Http\Controllers\RestaurantOrderReceiptController;
use App\Http\Controllers\RestaurantOrderWorkflowController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:10,1,guest-order:')->group(function (): void {
    Route::post('/r/{slug}/orders', [GuestRestaurantOrderController::class, 'store'])
        ->name('guest-orders.store');
});

Route::get('/o/{requestToken}', [GuestRestaurantOrderController::class, 'confirmation'])
    ->where('requestToken', '[A-Za-z0-9]{64}')
    ->name('guest-orders.confirmation');

Route::post('/o/{requestToken}/items', [GuestRestaurantOrderController::class, 'appendItems'])
    ->where('requestToken', '[A-Za-z0-9]{64}')
    ->middleware('throttle:10,1,guest-order-add-items:')
    ->name('guest-orders.append-items');

Route::get('/o/{requestToken}/payment-qr.svg', [GuestRestaurantOrderController::class, 'paymentQr'])
    ->where('requestToken', '[A-Za-z0-9]{64}')
    ->middleware('throttle:30,1,guest-order-payment-qr:')
    ->name('guest-orders.payment-qr');

Route::post('/o/{requestToken}/bill', [GuestRestaurantOrderPaymentController::class, 'requestBill'])
    ->where('requestToken', '[A-Za-z0-9]{64}')
    ->middleware('throttle:6,1,guest-order-bill:')->name('guest-orders.request-bill');
Route::post('/o/{requestToken}/payment-method', [GuestRestaurantOrderPaymentController::class, 'choosePaymentMethod'])
    ->where('requestToken', '[A-Za-z0-9]{64}')
    ->middleware('throttle:10,1,guest-order-payment-method:')->name('guest-orders.payment-method');
Route::post('/o/{requestToken}/payment-evidence', [GuestRestaurantOrderPaymentController::class, 'uploadEvidence'])
    ->where('requestToken', '[A-Za-z0-9]{64}')
    ->middleware('throttle:5,1,guest-order-payment-evidence:')->name('guest-orders.payment-evidence');

Route::get('/o/{requestToken}/status', [RestaurantOrderWorkflowController::class, 'guestStatus'])
    ->where('requestToken', '[A-Za-z0-9]{64}')
    ->middleware('throttle:120,1,guest-order-status:')
    ->name('guest-orders.status');

Route::get('/o/{requestToken}/receipt.pdf', [RestaurantOrderReceiptController::class, 'guest'])
    ->where('requestToken', '[A-Za-z0-9]{64}')
    ->middleware('throttle:30,1,guest-order-receipt:')
    ->name('guest-orders.receipt');

Route::get('/o/{requestToken}/receipt.{format}', [RestaurantOrderReceiptController::class, 'guest'])
    ->where(['requestToken' => '[A-Za-z0-9]{64}', 'format' => 'png|svg'])
    ->middleware('throttle:30,1,guest-order-receipt:')
    ->name('guest-orders.receipt-format');

Route::middleware('auth:web')->prefix('app/manage/{slug}/orders')->name('restaurant-orders.')
    ->controller(RestaurantOrderWorkflowController::class)->group(function (): void {
        Route::get('/payments', [RestaurantOrderPaymentController::class, 'index'])->name('payments');
        Route::post('/{order}/payment', [RestaurantOrderPaymentController::class, 'update'])
            ->where('order', '[0-9]{1,18}')
            ->middleware('throttle:60,1,upi-payment-review:')->name('payments.update');
        Route::get('/{order}/payment-evidence', [RestaurantOrderPaymentController::class, 'evidence'])
            ->where('order', '[0-9]{1,18}')
            ->middleware('throttle:30,1,order-payment-evidence:')->name('payments.evidence');
        Route::get('/kitchen', 'kitchen')->name('kitchen');
        Route::get('/kitchen/poll', 'kitchenPoll')->middleware('throttle:120,1,kitchen-poll:')->name('kitchen.poll');
        Route::post('/{order}/lines/{line}/status', 'updateLineStatus')
            ->where(['order' => '[0-9]{1,18}', 'line' => '[0-9]{1,18}'])
            ->middleware('throttle:60,1,kitchen-status:')->name('lines.status');
        Route::get('/{order}/receipt.pdf', [RestaurantOrderReceiptController::class, 'staff'])
            ->where('order', '[0-9]{1,18}')
            ->middleware('throttle:30,1,restaurant-order-receipt:')->name('receipt');
        Route::get('/{order}/receipt.{format}', [RestaurantOrderReceiptController::class, 'staff'])
            ->where(['order' => '[0-9]{1,18}', 'format' => 'png|svg'])
            ->middleware('throttle:30,1,restaurant-order-receipt:')->name('receipt-format');
    });
