<?php

use App\Http\Controllers\RestaurantQrCodeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('/app/manage/{slug}/qr-codes')
    ->controller(RestaurantQrCodeController::class)->name('workspace.qr-codes.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');

        Route::prefix('/{code}')->where(['code' => '[0-9]{1,18}'])->group(function () {
            Route::get('/edit', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::patch('/active', 'changeActive')->name('active');
            Route::post('/regenerate', 'regenerate')->name('regenerate');
        });
    });
