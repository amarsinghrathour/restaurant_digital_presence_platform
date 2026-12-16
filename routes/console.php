<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('platform:admin', function () {
    $name = $this->ask('Name');
    $email = strtolower(trim($this->ask('Email') ?? ''));
    $password = $this->secret('Password (at least 12 characters)');
    $attributes = validator(compact('name', 'email', 'password'), [
        'name' => 'required|string|max:255',
        'email' => 'required|email|max:255|unique:users,email',
        'password' => 'required|string|min:12|max:72',
    ])->validate();
    $admin = new User($attributes);
    $admin->is_platform_admin = true;
    $admin->save();
    $this->info('Platform administrator created.');
})->purpose('Create a platform administrator');

Schedule::call(fn () => DB::table('restaurant_registrations')
    ->where('expires_at', '<=', now())->delete())->daily()->name('prune-restaurant-registrations');

Schedule::call(fn () => DB::table('restaurant_invitations')
    ->where('expires_at', '<=', now()->subDays(7))->delete())->daily()->name('prune-restaurant-invitations');

Schedule::command('pricing:activate-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('plans:activate-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('whatsapp:dispatch-outbox --limit=50')->everyMinute()->withoutOverlapping();

Schedule::command('qr:prune-scans')->hourly()->withoutOverlapping();
