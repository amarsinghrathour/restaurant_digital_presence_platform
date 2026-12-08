<?php

use App\Http\Controllers\RestaurantServiceFeatureController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')
    ->prefix('app/manage/{slug}/service-features')
    ->name('workspace.features.')
    ->controller(RestaurantServiceFeatureController::class)
    ->group(function (): void {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
    });
