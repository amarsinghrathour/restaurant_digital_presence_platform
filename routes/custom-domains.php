<?php

use App\Domain\Restaurants\RestaurantPageType;
use App\Http\Controllers\CustomRestaurantPublicController;
use App\Http\Controllers\GuestRestaurantOrderController;
use App\Http\Controllers\GuestRestaurantOrderPaymentController;
use App\Http\Controllers\RestaurantDomainController;
use App\Http\Controllers\RestaurantOrderReceiptController;
use App\Http\Controllers\RestaurantOrderWorkflowController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('app/manage/{slug}/domains')->name('restaurant-domains.')
    ->controller(RestaurantDomainController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:12,1,domain-create:')->name('store');
        Route::post('/{domain}/verify-dns', 'verifyDns')->where('domain', '[0-9]{1,18}')
            ->middleware('throttle:12,1,domain-verify-dns:')->name('verify-dns');
        Route::post('/{domain}/verify-tls', 'verifyTls')->where('domain', '[0-9]{1,18}')
            ->middleware('throttle:6,1,domain-verify-tls:')->name('verify-tls');
        Route::delete('/{domain}', 'destroy')->where('domain', '[0-9]{1,18}')->name('destroy');
    });

Route::middleware('throttle:120,1,custom-domain-site:')->controller(CustomRestaurantPublicController::class)
    ->name('restaurant-domain-public.')->group(function (): void {
        Route::get('/.well-known/tableleaf-domain-tls-check/{proof}', 'tlsProbe')
            ->where('proof', '[a-f0-9]{64}')->name('tls-probe');
        Route::get('/menu', 'menu')->name('menu');
        Route::get('/menus/{menuSlug}', 'alternateMenu')->where('menuSlug', '[a-z0-9-]{1,100}')->name('alternate-menu');
        Route::get('/dish/{publicId}', 'dish')->whereUlid('publicId')->name('dish');
        Route::post('/orders', [GuestRestaurantOrderController::class, 'storeOnCustomDomain'])
            ->middleware('throttle:10,1,guest-order:')->name('orders');
        Route::get('/order/{requestToken}', [GuestRestaurantOrderController::class, 'confirmation'])
            ->where('requestToken', '[A-Za-z0-9]{64}')->name('order-confirmation');
        Route::post('/order/{requestToken}/items', [GuestRestaurantOrderController::class, 'appendItems'])
            ->where('requestToken', '[A-Za-z0-9]{64}')
            ->middleware('throttle:10,1,guest-order-add-items:')->name('order-append-items');
        Route::get('/order/{requestToken}/payment-qr.svg', [GuestRestaurantOrderController::class, 'paymentQr'])
            ->where('requestToken', '[A-Za-z0-9]{64}')
            ->middleware('throttle:30,1,guest-order-payment-qr:')->name('order-payment-qr');
        Route::post('/order/{requestToken}/bill', [GuestRestaurantOrderPaymentController::class, 'requestBill'])
            ->where('requestToken', '[A-Za-z0-9]{64}')
            ->middleware('throttle:6,1,guest-order-bill:')->name('order-request-bill');
        Route::post('/order/{requestToken}/payment-method', [GuestRestaurantOrderPaymentController::class, 'choosePaymentMethod'])
            ->where('requestToken', '[A-Za-z0-9]{64}')
            ->middleware('throttle:10,1,guest-order-payment-method:')->name('order-payment-method');
        Route::post('/order/{requestToken}/payment-evidence', [GuestRestaurantOrderPaymentController::class, 'uploadEvidence'])
            ->where('requestToken', '[A-Za-z0-9]{64}')
            ->middleware('throttle:5,1,guest-order-payment-evidence:')->name('order-payment-evidence');
        Route::get('/order/{requestToken}/status', [RestaurantOrderWorkflowController::class, 'guestStatus'])
            ->where('requestToken', '[A-Za-z0-9]{64}')
            ->middleware('throttle:120,1,guest-order-status:')->name('order-status');
        Route::get('/order/{requestToken}/receipt.pdf', [RestaurantOrderReceiptController::class, 'guest'])
            ->where('requestToken', '[A-Za-z0-9]{64}')
            ->middleware('throttle:30,1,guest-order-receipt:')->name('order-receipt');
        Route::get('/order/{requestToken}/receipt.{format}', [RestaurantOrderReceiptController::class, 'guest'])
            ->where(['requestToken' => '[A-Za-z0-9]{64}', 'format' => 'png|svg'])
            ->middleware('throttle:30,1,guest-order-receipt:')->name('order-receipt-format');
        Route::get('/sitemap.xml', 'sitemap')->name('sitemap');
        Route::get('/site-media/{key}', 'siteMedia')->whereUlid('key')->name('site-media');
        Route::get('/legacy-media/{file}', 'legacyMedia')
            ->where('file', '[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)')->name('legacy-media');
        Route::get('/{type}', 'page')->whereIn('type', array_column(RestaurantPageType::cases(), 'value'))->name('page');
    });
