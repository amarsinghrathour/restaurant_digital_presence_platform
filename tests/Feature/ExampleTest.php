<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Your restaurant’s QR identity, live in minutes.')
            ->assertSee(route('filament.platform.auth.login'), false)
            ->assertSee(route('filament.restaurant.auth.login'), false)
            ->assertSee('New restaurant registration is currently by invitation.')
            ->assertDontSee(route('menu.show', ['slug' => 'tableleaf-demo']), false)
            ->assertDontSee('name="slug"', false)
            ->assertDontSee('onsubmit="return false;"');
    }

    public function test_landing_page_claim_form_uses_the_registration_route_when_signups_are_open(): void
    {
        config()->set('platform.public_registration_enabled', true);

        $this->get('/')
            ->assertOk()
            ->assertSee(route('restaurant.registration.create'), false)
            ->assertSee('tableleaf.co/r/')
            ->assertSee('name="slug"', false)
            ->assertSee('method="get"', false)
            ->assertDontSee('onsubmit="return false;"');
    }
}
