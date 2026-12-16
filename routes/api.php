<?php

use App\Http\Controllers\SchedulerTriggerController;
use App\Http\Middleware\AuthenticateSchedulerTrigger;
use Illuminate\Support\Facades\Route;

require __DIR__.'/whatsapp-webhook.php';

Route::post('/operations/scheduler/run', SchedulerTriggerController::class)
    ->middleware([AuthenticateSchedulerTrigger::class, 'throttle:2,1'])
    ->name('operations.scheduler.run');
