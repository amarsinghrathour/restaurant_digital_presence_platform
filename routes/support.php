<?php

use App\Http\Controllers\SupportTicketController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('app/support/{slug}')->name('support.restaurant.')->group(function (): void {
    Route::get('/', [SupportTicketController::class, 'restaurantIndex'])->name('index');
    Route::post('/tickets', [SupportTicketController::class, 'restaurantCreate'])->name('store');
    Route::get('/tickets/{ticketId}', [SupportTicketController::class, 'restaurantShow'])->whereNumber('ticketId')->name('show');
    Route::post('/tickets/{ticketId}/messages', [SupportTicketController::class, 'restaurantReply'])->whereNumber('ticketId')->name('reply');
});

Route::middleware('auth:platform')->prefix('platform/support')->name('support.platform.')->group(function (): void {
    Route::get('/', [SupportTicketController::class, 'platformIndex'])->name('index');
    Route::get('/{ticketId}', [SupportTicketController::class, 'platformShow'])->whereNumber('ticketId')->name('show');
    Route::post('/{ticketId}/messages', [SupportTicketController::class, 'platformReply'])->whereNumber('ticketId')->name('reply');
    Route::patch('/{ticketId}/status', [SupportTicketController::class, 'platformStatus'])->whereNumber('ticketId')->name('status');
});
