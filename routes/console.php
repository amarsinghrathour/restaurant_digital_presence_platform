<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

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
