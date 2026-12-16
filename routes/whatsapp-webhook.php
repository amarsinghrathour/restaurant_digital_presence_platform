<?php

use App\Http\Controllers\MetaWhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('/webhooks/meta/whatsapp')->name('whatsapp.webhook.')
    ->middleware('throttle:120,1')
    ->controller(MetaWhatsAppWebhookController::class)
    ->group(function (): void {
        Route::get('/', 'verify')->name('verify');
        Route::post('/', 'receive')->name('receive');
    });
