<?php

use App\Http\Controllers\WebsiteSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('app/manage/{slug}/website')->controller(WebsiteSettingsController::class)
    ->name('website.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/profile', 'updateProfile')->name('profile');
        Route::put('/pages/{type}', 'updatePage')->name('page');
    });
