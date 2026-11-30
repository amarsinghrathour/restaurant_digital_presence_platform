<?php

use App\Http\Controllers\RestaurantInvitationController;
use App\Http\Controllers\RestaurantStaffController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('app/staff/{slug}')->controller(RestaurantStaffController::class)->name('staff.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/invitations', 'invite')->name('invite');
        Route::post('/invitations/{invitation}/resend', 'resend')->where('invitation', '[0-9]{1,18}')->name('resend');
        Route::delete('/invitations/{invitation}', 'revokeInvitation')->where('invitation', '[0-9]{1,18}')->name('revoke-invitation');
        Route::patch('/members/{member}', 'role')->where('member', '[0-9]{1,18}')->name('role');
        Route::delete('/members/{member}', 'revokeMember')->where('member', '[0-9]{1,18}')->name('revoke-member');
    });
});

Route::prefix('staff-invitations')->controller(RestaurantInvitationController::class)->name('staff.invitation.')->group(function () {
    Route::get('/{token}', 'show')->where('token', '[a-f0-9]{64}')->middleware('throttle:30,1')->name('show');
    Route::post('/{token}', 'accept')->where('token', '[a-f0-9]{64}')->middleware('throttle:8,1')->name('accept');
});
