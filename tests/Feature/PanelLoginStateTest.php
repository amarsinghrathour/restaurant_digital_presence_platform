<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Filament\Pages\PanelLogin;
use App\Models\Restaurant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PanelLoginStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_restaurant_user_is_redirected_from_the_restaurant_login_page(): void
    {
        $user = User::factory()->create();
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room']);
        $restaurant->users()->attach($user, ['role' => RestaurantRole::Owner->value]);

        $this->actingAs($user, 'web')->get('/app/login')
            ->assertRedirect(route('workspace.overview', ['restaurant' => $restaurant->slug]));
    }

    public function test_signed_in_platform_admin_is_redirected_from_the_platform_login_page(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($admin, 'platform')->get('/platform/login')->assertRedirect('/platform');
    }

    public function test_restaurant_login_shows_invalid_credential_errors_and_keeps_the_user_logged_out(): void
    {
        $user = User::factory()->create(['password' => 'known-valid-password']);
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room']);
        $restaurant->users()->attach($user, ['role' => RestaurantRole::Owner->value]);
        Filament::setCurrentPanel(Filament::getPanel('restaurant'));
        $message = __('filament-panels::auth/pages/login.messages.failed');

        Livewire::test(PanelLogin::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'incorrect-password-not-logged-in')
            ->call('authenticate')
            ->assertHasErrors('data.email')
            ->assertSee($message);

        $this->assertGuest('web');
    }

    public function test_platform_login_shows_invalid_credential_errors_and_keeps_the_admin_logged_out(): void
    {
        $admin = User::factory()->create([
            'is_platform_admin' => true,
            'password' => 'known-valid-password',
        ]);
        Filament::setCurrentPanel(Filament::getPanel('platform'));
        $message = __('filament-panels::auth/pages/login.messages.failed');

        Livewire::test(PanelLogin::class)
            ->set('data.email', $admin->email)
            ->set('data.password', 'incorrect-password-not-logged-in')
            ->call('authenticate')
            ->assertHasErrors('data.email')
            ->assertSee($message);

        $this->assertGuest('platform');
    }

    public function test_restaurant_session_does_not_authenticate_the_platform_panel(): void
    {
        $restaurantUser = User::factory()->create();
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room']);
        $restaurant->users()->attach($restaurantUser, ['role' => RestaurantRole::Owner->value]);

        $this->actingAs($restaurantUser, 'web')
            ->get('/platform')
            ->assertRedirect('/platform/login');
        $this->assertAuthenticatedAs($restaurantUser, 'web');
        $this->assertGuest('platform');
    }

    public function test_platform_session_does_not_authenticate_the_restaurant_panel(): void
    {
        $platformAdmin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($platformAdmin, 'platform')->get('/app')
            ->assertRedirect('/app/login');
        $this->assertAuthenticatedAs($platformAdmin, 'platform');
        $this->assertGuest('web');
    }
}
