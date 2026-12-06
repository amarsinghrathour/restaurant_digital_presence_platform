<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class PlatformAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_mfa_setting_controls_onboarding_access(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $response = $this->actingAs($admin, 'platform')->get('/platform');

        if (config('platform.mfa_required')) {
            $response->assertRedirect('/platform/multi-factor-authentication/set-up');

            return;
        }

        $response->assertOk();
    }

    public function test_platform_login_requires_a_valid_authenticator_code(): void
    {
        $admin = User::factory()->create([
            'is_platform_admin' => true,
            'password' => 'testing-admin-password',
        ]);
        $secret = AppAuthentication::make()->generateSecret();
        $admin->saveAppAuthenticationSecret($secret);
        Filament::setCurrentPanel(Filament::getPanel('platform'));

        $login = Livewire::test(Login::class)
            ->set('data.email', $admin->email)
            ->set('data.password', 'testing-admin-password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertGuest('platform');
        $login->set('data.multiFactor.app.code', 'invalid')
            ->call('authenticate')
            ->assertHasErrors('data.multiFactor.app.code');
        $this->assertGuest('platform');

        $login->set('data.multiFactor.app.code', (new Google2FA)->getCurrentOtp($secret))
            ->call('authenticate')
            ->assertHasNoErrors();
        $this->assertAuthenticatedAs($admin, 'platform');
        $this->assertGuest('web');
    }

    public function test_platform_admin_can_sign_in_without_an_authenticator_when_mfa_is_disabled(): void
    {
        config()->set('platform.mfa_required', false);
        $admin = User::factory()->create([
            'is_platform_admin' => true,
            'password' => 'testing-admin-password',
        ]);
        Filament::setCurrentPanel(Filament::getPanel('platform'));

        Livewire::test(Login::class)
            ->set('data.email', $admin->email)
            ->set('data.password', 'testing-admin-password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($admin, 'platform');
    }

    public function test_platform_recovery_codes_are_single_use(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $unusedCode = Hash::make('unused-recovery-code');
        $admin->saveAppAuthenticationRecoveryCodes([Hash::make('test-recovery-code'), $unusedCode]);
        $provider = AppAuthentication::make()->recoverable();

        $this->assertTrue($provider->verifyRecoveryCode('test-recovery-code', $admin));
        $this->assertFalse($provider->verifyRecoveryCode('test-recovery-code', $admin));
        $this->assertSame([$unusedCode], $admin->fresh()->getAppAuthenticationRecoveryCodes());
    }

    public function test_revoked_platform_admin_cannot_onboard_a_restaurant(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $admin->saveAppAuthenticationSecret('testing-secret');
        $this->actingAs($admin, 'platform');
        $admin->forceFill(['is_platform_admin' => false])->save();
        $this->actingAs($admin->fresh(), 'platform')->post(route('platform.admin.restaurants.store'), [
            'name' => 'Unauthorized Restaurant',
            'owner_name' => 'Unauthorized Owner',
            'owner_email' => 'unauthorized@example.test',
            'password' => 'long-testing-password',
        ])->assertForbidden();

        $this->assertDatabaseCount('restaurants', 0);
        $this->assertDatabaseCount('restaurant_audit_entries', 0);
    }
}
