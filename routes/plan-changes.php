<?php

use App\Http\Controllers\PlatformPlanChangeController;
use App\Http\Controllers\RestaurantPlanController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('app/plans/{slug}')->name('restaurant-plans.')->group(function (): void {
    Route::get('/', [RestaurantPlanController::class, 'index'])->name('index');
    Route::post('/requests', [RestaurantPlanController::class, 'request'])->middleware('throttle:8,1')->name('request');
});

Route::middleware('auth:platform')->prefix('platform/plan-requests')->name('platform.admin.plan-changes.')->group(function (): void {
    Route::get('/', [PlatformPlanChangeController::class, 'index'])->name('index');
    Route::post('/{changeId}/approve', [PlatformPlanChangeController::class, 'approve'])->whereNumber('changeId')->name('approve');
    Route::post('/{changeId}/reject', [PlatformPlanChangeController::class, 'reject'])->whereNumber('changeId')->name('reject');
});
