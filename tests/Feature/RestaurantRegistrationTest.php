<?php

namespace Tests\Feature;

use App\Filament\Pages\RequestRestaurantPasswordReset;
use App\Models\Restaurant;
use App\Models\User;
use App\Notifications\RestaurantRegistrationLink;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Mockery;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class RestaurantRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('platform.public_registration_enabled', true);
    }

    public function test_email_confirmation_creates_a_verified_owner_and_draft_restaurant(): void
    {
        Notification::fake();
        $this->get(route('restaurant.registration.create'))->assertOk()->assertSee('Register your restaurant');
        $url = $this->requestRegistration();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('restaurants', 0);
        $this->assertDatabaseCount('restaurant_user', 0);
        $this->get($url)->assertOk()->assertSee('Green Room')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertDatabaseCount('users', 0);

        foreach (['short', 'my-invalid-password'.chr(0), str_repeat('é', 37)] as $invalidPassword) {
            $this->from($url)->post($url, ['password' => $invalidPassword, 'password_confirmation' => $invalidPassword])
                ->assertRedirect($url)->assertSessionHasErrors('password');
        }

        $this->post($url, $this->password())->assertRedirectToRoute('filament.restaurant.auth.login');
        $this->assertGuest('web');
        $restaurant = Restaurant::where('slug', 'green-room')->sole();
        $owner = $restaurant->users()->sole();
        $this->assertSame('owner@example.com', $owner->email);
        $this->assertNotNull($owner->email_verified_at);
        $this->assertTrue(Hash::check($this->password()['password'], $owner->password));
        $this->assertDatabaseHas('restaurant_audit_entries', [
            'restaurant_id' => $restaurant->id,
            'actor_id' => $owner->id,
            'action' => 'restaurant.registered',
        ]);
        $this->get('/r/green-room/menu')->assertNotFound();
        $this->actingAs($owner, 'web')->get('/app')->assertOk();
    }

    public function test_registration_page_prefills_a_suggested_slug_from_the_landing_page(): void
    {
        $this->get(route('restaurant.registration.create', ['slug' => 'Green Room Bistro']))
            ->assertOk()
            ->assertSee('name="slug" value="green-room-bistro"', false);
    }

    public function test_registration_page_ignores_overlong_slug_suggestions(): void
    {
        $this->get(route('restaurant.registration.create', ['slug' => str_repeat('a', 101)]))
            ->assertOk()
            ->assertSee('name="slug" value=""', false);
    }

    public function test_altered_and_expired_registration_links_cannot_confirm(): void
    {
        Notification::fake();
        $url = $this->requestRegistration();

        $this->get($url.'&changed=1')->assertForbidden();
        $this->post($url.'&changed=1', $this->password())->assertForbidden();
        $this->travel(31)->minutes();
        $this->get($url)->assertForbidden();
        $this->post($url, $this->password())->assertForbidden();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('restaurants', 0);
    }

    public function test_consumed_link_cannot_be_replayed(): void
    {
        Notification::fake();
        $url = $this->requestRegistration();
        $this->post($url, $this->password())->assertRedirectToRoute('filament.restaurant.auth.login');

        $this->get($url)->assertGone();
        $this->post($url, $this->password())->assertGone();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('restaurants', 1);
    }

    public function test_conflicting_registrations_do_not_create_or_attach_accounts(): void
    {
        Notification::fake();
        $winner = $this->requestRegistration();
        $slugConflict = $this->requestRegistration(email: 'other-owner@example.com');
        $emailConflict = $this->requestRegistration(slug: 'other-restaurant');

        $this->post($winner, $this->password())->assertRedirectToRoute('filament.restaurant.auth.login');
        foreach ([$slugConflict, $emailConflict] as $url) {
            $this->post($url, $this->password())->assertRedirectToRoute('restaurant.registration.create')
                ->assertSessionHasErrors('registration');
            $this->get($url)->assertGone();
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('restaurants', 1);
        $this->assertDatabaseCount('restaurant_user', 1);
    }

    public function test_existing_email_gets_generic_response_without_another_signup_link(): void
    {
        User::factory()->create(['email' => 'owner@example.com']);
        Notification::fake();

        $this->post(route('restaurant.registration.store'), [
            'name' => 'Green Room',
            'slug' => 'green-room',
            'owner_name' => 'Green Room Owner',
            'owner_email' => 'OWNER@example.com',
        ])->assertRedirectToRoute('restaurant.registration.create')->assertSessionHas(
            'status',
            'If this address can be used for registration, we will email a link to continue.',
        );

        Notification::assertNothingSent();
        $this->assertDatabaseCount('restaurant_registrations', 0);
    }

    public function test_mail_transport_failure_keeps_generic_response_and_logs_only_registration_id(): void
    {
        $this->withoutExceptionHandling();
        Log::spy();
        Notification::partialMock()->shouldReceive('send')->once()
            ->with(Mockery::type(AnonymousNotifiable::class), Mockery::type(RestaurantRegistrationLink::class))
            ->andThrow(new TransportException('Sensitive mail transport details'));

        $this->post(route('restaurant.registration.store'), [
            'name' => 'Green Room',
            'slug' => 'green-room',
            'owner_name' => 'Green Room Owner',
            'owner_email' => 'owner@example.com',
        ])->assertRedirectToRoute('restaurant.registration.create')->assertSessionHas(
            'status',
            'If this address can be used for registration, we will email a link to continue.',
        );

        $pending = DB::table('restaurant_registrations')->sole();
        $this->assertNotNull($pending->expires_at);
        $this->assertDatabaseCount('users', 0);
        Log::shouldHaveReceived('warning')->once()->with(
            'Restaurant registration email delivery failed.',
            ['registration_id' => $pending->id],
        );
    }

    public function test_restaurant_owner_can_use_filament_password_recovery(): void
    {
        config(['app.url' => 'http://localhost']);
        Notification::fake();
        $url = $this->requestRegistration();
        $this->post($url, $this->password())->assertRedirectToRoute('filament.restaurant.auth.login');
        $owner = User::where('email', 'owner@example.com')->sole();

        Filament::setCurrentPanel(Filament::getPanel('restaurant'));
        $this->get(route('filament.restaurant.auth.password-reset.request'))->assertOk();

        Livewire::test(RequestRestaurantPasswordReset::class)
            ->fillForm(['email' => $owner->email])
            ->call('request')
            ->assertHasNoErrors();

        $resetUrl = '';
        Notification::assertSentTo($owner, ResetPasswordNotification::class,
            function (ResetPasswordNotification $notification) use (&$resetUrl): bool {
                $resetUrl = $notification->url;

                return str_starts_with($resetUrl, 'http://localhost/app/');
            });

        $this->get($resetUrl)->assertOk();
        parse_str((string) parse_url($resetUrl, PHP_URL_QUERY), $query);
        Livewire::withQueryParams($query)
            ->test(ResetPassword::class)
            ->fillForm([
                'password' => 'my-updated-local-password',
                'passwordConfirmation' => 'my-updated-local-password',
            ])
            ->call('resetPassword')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('my-updated-local-password', $owner->fresh()->password));
    }

    public function test_password_recovery_rejects_mismatched_origin(): void
    {
        config(['app.url' => 'https://tableleaf.example']);
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel('restaurant'));

        Livewire::test(RequestRestaurantPasswordReset::class)
            ->fillForm(['email' => 'owner@example.com'])
            ->call('request')
            ->assertForbidden();

        Notification::assertNothingSent();
    }

    private function requestRegistration(string $email = 'OWNER@example.com', string $slug = 'green-room'): string
    {
        $this->post(route('restaurant.registration.store'), [
            'name' => 'Green Room',
            'slug' => $slug,
            'owner_name' => 'Green Room Owner',
            'owner_email' => $email,
        ])->assertRedirectToRoute('restaurant.registration.create');

        $notifications = Notification::sent(
            new AnonymousNotifiable,
            RestaurantRegistrationLink::class,
            fn (RestaurantRegistrationLink $notification, array $channels, AnonymousNotifiable $recipient): bool => $recipient->routes['mail'] === strtolower($email),
        );
        $this->assertNotEmpty($notifications);

        return $notifications->last()->url;
    }

    /** @return array{password: string, password_confirmation: string} */
    private function password(): array
    {
        return [
            'password' => 'my-strong-local-password',
            'password_confirmation' => 'my-strong-local-password',
        ];
    }
}
