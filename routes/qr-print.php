<?php

use App\Http\Controllers\RestaurantQrPrintController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:web', 'throttle:60,1,qr-exports:'])
    ->prefix('app/manage/{slug}/qr-print/{key}')
    ->name('workspace.qr-prints.')
    ->controller(RestaurantQrPrintController::class)
    ->group(function () {
        Route::get('/', 'show')->whereUlid('key')->name('show');
        Route::get('/{format}', 'download')->whereUlid('key')->whereIn('format', ['svg', 'png', 'pdf'])->name('download');
    });
