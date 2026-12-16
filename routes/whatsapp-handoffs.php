<?php

use App\Http\Controllers\RestaurantWhatsAppHandoffController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')
    ->prefix('app/manage/{slug}/whatsapp/handoffs')
    ->name('whatsapp.handoffs.')
    ->controller(RestaurantWhatsAppHandoffController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::patch('/{handoff}/resolve', 'resolve')->whereNumber('handoff')->name('resolve');
    });
