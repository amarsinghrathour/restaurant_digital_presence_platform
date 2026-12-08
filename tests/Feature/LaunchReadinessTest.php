<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class LaunchReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_is_closed_by_default_for_a_client_review_pilot(): void
    {
        $this->assertFalse(config('platform.public_registration_enabled'));
        $this->get(route('restaurant.registration.create'))->assertNotFound();
        $this->post(route('restaurant.registration.store'), [
            'name' => 'Harbor Table',
            'slug' => 'harbor-table',
            'owner_name' => 'Restaurant Owner',
            'owner_email' => 'owner@example.test',
        ])->assertNotFound();

        $registration = (string) Str::uuid();
        DB::table('restaurant_registrations')->insert([
            'id' => $registration,
            'name' => 'Harbor Table',
            'slug' => 'harbor-table',
            'owner_name' => 'Restaurant Owner',
            'owner_email' => 'owner@example.test',
            'expires_at' => now()->addMinutes(30),
        ]);
        $signedUrl = URL::temporarySignedRoute('restaurant.registration.verify', now()->addMinutes(30), [
            'registration' => $registration,
        ], absolute: false);

        $this->get($signedUrl)->assertNotFound();
        $this->post($signedUrl, [
            'password' => 'Correct-Horse-Battery-Staple-10',
            'password_confirmation' => 'Correct-Horse-Battery-Staple-10',
        ])->assertNotFound();

        $this->assertDatabaseCount('restaurant_registrations', 1);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('restaurants', 0);
    }

    public function test_http_responses_include_baseline_security_headers_without_hsts(): void
    {
        $response = $this->get('/')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $this->assertFalse($response->headers->has('Strict-Transport-Security'));
    }

    public function test_https_responses_add_hsts(): void
    {
        $this->get('https://localhost/')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_security_headers_cover_the_platform_login_page(): void
    {
        $this->get(route('filament.platform.auth.login'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }
}
