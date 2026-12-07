<?php

use App\Http\Controllers\RestaurantCatalogController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('app/catalog/{slug}')->controller(RestaurantCatalogController::class)
    ->name('workspace.catalog.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/categories', 'categories')->name('categories');
        Route::get('/dishes', 'dishes')->name('dishes');
        Route::post('/menus/{menu?}', 'save')->where('menu', '[0-9]{1,18}')->name('save');
        Route::post('/menus/{menu}/default', 'makeDefault')->where('menu', '[0-9]{1,18}')->name('default');
        Route::post('/categories/{category}/placements', 'place')->where('category', '[0-9]{1,18}')->name('place');
        Route::delete('/categories/{category}/placements/{dish}', 'remove')
            ->where(['category' => '[0-9]{1,18}', 'dish' => '[0-9]{1,18}'])->name('remove');
    });
