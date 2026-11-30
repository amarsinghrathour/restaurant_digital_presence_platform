<?php

use App\Http\Controllers\RestaurantRegistrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('app/register')
    ->name('restaurant.registration.')
    ->middleware('guest:web')
    ->controller(RestaurantRegistrationController::class)
    ->group(function (): void {
        Route::get('/', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:6,1,restaurant-registration')->name('store');

        Route::middleware(['signed:relative', 'throttle:12,1,restaurant-registration-confirmation'])->group(function (): void {
            Route::get('/{registration}', 'show')->whereUuid('registration')->name('verify');
            Route::post('/{registration}', 'confirm')->whereUuid('registration')->name('confirm');
        });
    });
