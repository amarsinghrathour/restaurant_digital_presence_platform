<?php

use App\Http\Controllers\ThemeStudioController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('app/theme-studio/{slug}')->name('theme-studio.')
    ->controller(ThemeStudioController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'save')->name('save');
        Route::post('/preview', 'preview')->middleware('throttle:120,1,theme-preview:')->name('preview');
        Route::post('/history/{publication}/rollback', 'rollback')
            ->where('publication', '[0-9]{1,18}')->name('rollback');
    });
