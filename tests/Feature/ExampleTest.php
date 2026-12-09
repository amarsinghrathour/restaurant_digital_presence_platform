<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/')
            ->assertOk()
            ->assertSee('Your restaurant’s QR identity, live in minutes.')
            ->assertSee(route('filament.restaurant.auth.login'), false)
            ->assertDontSee('Platform admin')
            ->assertDontSee(route('filament.platform.auth.login'), false)
            ->assertSee('New restaurant registration is currently by invitation.')
            ->assertDontSee(route('menu.show', ['slug' => 'tableleaf-demo']), false)
            ->assertDontSee('name="slug"', false)
            ->assertDontSee('onsubmit="return false;"');

        $headerNavigation = Str::before(Str::after($response->getContent(), '<nav class="saas-navigation"'), '</nav>');

        $this->assertSame(1, substr_count($headerNavigation, 'Restaurant sign in'));
    }

    public function test_landing_page_claim_form_uses_the_registration_route_when_signups_are_open(): void
    {
        config()->set('platform.public_registration_enabled', true);

        $response = $this->get('/')
            ->assertOk()
            ->assertSee('Start free')
            ->assertSee(route('restaurant.registration.create'), false)
            ->assertDontSee('Platform admin')
            ->assertDontSee(route('filament.platform.auth.login'), false)
            ->assertSee('tableleaf.co/r/')
            ->assertSee('name="slug"', false)
            ->assertSee('method="get"', false)
            ->assertDontSee('onsubmit="return false;"');

        $headerNavigation = Str::before(Str::after($response->getContent(), '<nav class="saas-navigation"'), '</nav>');

        $this->assertSame(1, substr_count($headerNavigation, 'Restaurant sign in'));
    }

    public function test_signed_in_restaurant_user_sees_workspace_actions_instead_of_sign_in_actions(): void
    {
        config()->set('platform.public_registration_enabled', true);

        $user = User::factory()->create();
        $restaurant = Restaurant::create(['name' => 'Workspace Café', 'slug' => 'workspace-cafe']);
        $restaurant->users()->attach($user, ['role' => RestaurantRole::Owner->value]);

        $response = $this->actingAs($user, 'web')->get('/')->assertOk()
            ->assertSee(route('workspace.overview'), false)
            ->assertSee('Open workspace')
            ->assertDontSee('Restaurant sign in')
            ->assertDontSee('Open existing workspace')
            ->assertDontSee('Start free')
            ->assertDontSee('name="slug"', false)
            ->assertDontSee(route('filament.restaurant.auth.login'), false);

        $headerNavigation = Str::before(Str::after($response->getContent(), '<nav class="saas-navigation"'), '</nav>');

        $this->assertSame(1, substr_count($headerNavigation, 'Open workspace'));
        $this->assertSame(3, substr_count($response->getContent(), route('workspace.overview')));
    }

    public function test_platform_admin_session_does_not_show_restaurant_workspace_actions(): void
    {
        $platformAdmin = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($platformAdmin, 'platform')->get('/')->assertOk()
            ->assertSee('Restaurant sign in')
            ->assertDontSee('Open workspace')
            ->assertDontSee('href="'.route('workspace.overview').'"', false);
    }
}
