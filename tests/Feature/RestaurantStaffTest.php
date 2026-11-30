<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\RestaurantInvitation;
use App\Models\User;
use App\Notifications\RestaurantStaffInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RestaurantStaffTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_invite_a_verified_user_with_one_use_and_without_exposing_the_token_at_rest(): void
    {
        Notification::fake();
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden']);
        $owner = $this->member($restaurant, RestaurantRole::Owner);
        $staffEmail = 'staff@example.com';
        $this->actingAs($owner, 'web')->get(route('staff.index', $restaurant->slug))
            ->assertOk()->assertSee('Invite staff');
        $this->post(route('staff.invite', $restaurant->slug), ['email' => 'STAFF@example.com', 'role' => 'menu_editor'])
            ->assertRedirect(route('staff.index', $restaurant->slug));
        $url = $this->invitationUrl($staffEmail);
        $token = basename($url);

        $invitation = RestaurantInvitation::sole();
        $this->assertSame(hash('sha256', $token), $invitation->token_digest);
        $this->assertArrayNotHasKey('token_digest', $invitation->toArray());
        $this->assertDatabaseHas('restaurant_audit_entries', ['action' => 'staff.invited', 'actor_id' => $owner->id]);

        $this->get($url)->assertForbidden();
        $this->post($url)->assertForbidden();
        Auth::guard('web')->logout();

        $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('Join Garden');
        $password = 'local-test-password';
        $this->post($url, [
            'name' => 'Menu Editor',
            'password' => $password,
            'password_confirmation' => $password,
            'role' => 'owner',
            'email' => 'replacement@example.com',
        ])->assertRedirect(route('filament.restaurant.pages.workspace', ['restaurant' => 'garden']));

        $staff = User::where('email', $staffEmail)->sole();
        $this->assertAuthenticatedAs($staff, 'web');
        $this->assertNotNull($staff->email_verified_at);
        $this->assertNotNull($invitation->refresh()->accepted_at);
        $this->assertSame(RestaurantRole::MenuEditor, $staff->restaurantRole($restaurant));
        $this->assertDatabaseMissing('users', ['email' => 'replacement@example.com']);
        $this->assertDatabaseHas('restaurant_audit_entries', ['action' => 'staff.invitation_accepted', 'actor_id' => $staff->id]);
        $this->post($url)->assertGone();
        $this->get(route('staff.index', $restaurant->slug))->assertForbidden();
    }

    public function test_manager_cannot_assign_manager_or_owner_and_cannot_mutate_outside_the_restaurant(): void
    {
        Notification::fake();
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden']);
        $other = Restaurant::create(['name' => 'Farm', 'slug' => 'farm']);
        $owner = $this->member($restaurant, RestaurantRole::Owner);
        $manager = $this->member($restaurant, RestaurantRole::Manager);
        $viewer = $this->member($restaurant, RestaurantRole::Viewer);
        $foreignMember = $this->member($other, RestaurantRole::Viewer);
        $foreignInvite = RestaurantInvitation::factory()->create(['restaurant_id' => $other->id]);

        $this->actingAs($manager, 'web');
        $this->get(route('staff.index', $restaurant->slug))->assertOk();
        $this->get(route('staff.index', $other->slug))->assertNotFound();

        foreach (['manager', 'owner'] as $role) {
            $this->post(route('staff.invite', $restaurant->slug), ['email' => 'new@example.com', 'role' => $role])
                ->assertForbidden();
            $this->patch(route('staff.role', [$restaurant->slug, $viewer]), ['role' => $role])->assertForbidden();
        }
        Notification::assertNothingSent();

        $this->patch(route('staff.role', [$restaurant->slug, $viewer]), ['role' => 'pricing_manager'])->assertRedirect();
        $this->assertSame(RestaurantRole::PricingManager, $viewer->restaurantRole($restaurant));
        $this->delete(route('staff.revoke-member', [$restaurant->slug, $owner]))->assertForbidden();
        $this->delete(route('staff.revoke-member', [$restaurant->slug, $foreignMember]))->assertNotFound();
        $this->delete(route('staff.revoke-invitation', [$restaurant->slug, $foreignInvite]))->assertNotFound();
        $this->assertSame(RestaurantRole::Owner, $owner->restaurantRole($restaurant));
        $this->assertSame(RestaurantRole::Viewer, $foreignMember->restaurantRole($other));
        $this->assertDatabaseHas('restaurant_audit_entries', ['action' => 'staff.role_changed', 'actor_id' => $manager->id]);
    }

    public function test_resend_revokes_old_links_and_existing_staff_must_authenticate_after_revocation(): void
    {
        Notification::fake();
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden']);
        $owner = $this->member($restaurant, RestaurantRole::Owner);
        $staff = $this->member($restaurant, RestaurantRole::Viewer);
        $this->actingAs($owner, 'web');
        $this->delete(route('staff.revoke-member', [$restaurant->slug, $staff]))->assertRedirect();
        $this->assertNull($staff->restaurantRole($restaurant));

        $this->post(route('staff.invite', $restaurant->slug), ['email' => $staff->email, 'role' => 'viewer'])
            ->assertRedirect();
        $original = RestaurantInvitation::sole();
        $originalUrl = $this->invitationUrl($staff->email);
        $this->post(route('staff.resend', [$restaurant->slug, $original]))->assertRedirect();
        $renewedUrl = $this->invitationUrl($staff->email);
        $this->assertNotSame($originalUrl, $renewedUrl);
        $this->assertNotNull($original->refresh()->revoked_at);
        $this->get($originalUrl)->assertGone();

        Auth::guard('web')->logout();
        $this->from($renewedUrl)->post($renewedUrl, ['password' => 'incorrect'])
            ->assertRedirect($renewedUrl)->assertSessionHasErrors('password');
        $this->assertGuest('web');
        $this->assertNull($staff->restaurantRole($restaurant));
        $this->post($renewedUrl, ['password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($staff, 'web');
        $this->assertSame(RestaurantRole::Viewer, $staff->restaurantRole($restaurant));
        $this->assertSame(2, User::count());
    }

    public function test_expired_and_explicitly_revoked_links_cannot_grant_membership(): void
    {
        Notification::fake();
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden']);
        $owner = $this->member($restaurant, RestaurantRole::Owner);
        $this->actingAs($owner, 'web');
        $this->post(route('staff.invite', $restaurant->slug), ['email' => 'staff@example.com', 'role' => 'viewer']);
        $expiredUrl = $this->invitationUrl('staff@example.com');
        $expired = RestaurantInvitation::sole();
        $expired->update(['expires_at' => now()->subSecond()]);
        $this->get($expiredUrl)->assertGone();

        $this->post(route('staff.resend', [$restaurant->slug, $expired]))->assertRedirect();
        $revokedUrl = $this->invitationUrl('staff@example.com');
        $revoked = RestaurantInvitation::whereNull('revoked_at')->sole();
        $this->delete(route('staff.revoke-invitation', [$restaurant->slug, $revoked]))->assertRedirect();
        $this->assertDatabaseHas('restaurant_audit_entries', ['action' => 'staff.invitation_revoked', 'actor_id' => $owner->id]);

        Auth::guard('web')->logout();
        $this->post($expiredUrl)->assertGone();
        $this->post($revokedUrl)->assertGone();
        $this->assertSame(1, $restaurant->users()->count());
    }

    public function test_staff_changes_only_affect_membership_in_the_selected_restaurant(): void
    {
        Notification::fake();
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden']);
        $other = Restaurant::create(['name' => 'Farm', 'slug' => 'farm']);
        $owner = $this->member($restaurant, RestaurantRole::Owner);
        $staff = $this->member($other, RestaurantRole::Manager);

        $this->actingAs($owner, 'web')->post(route('staff.invite', $restaurant->slug), [
            'email' => $staff->email, 'role' => 'viewer',
        ])->assertRedirect();
        $url = $this->invitationUrl($staff->email);
        $this->actingAs($staff, 'web')->post($url)->assertRedirect();
        $this->assertSame(RestaurantRole::Viewer, $staff->restaurantRole($restaurant));
        $this->assertSame(RestaurantRole::Manager, $staff->restaurantRole($other));

        $this->actingAs($owner, 'web')->delete(route('staff.revoke-member', [$restaurant->slug, $staff]))->assertRedirect();
        $this->actingAs($staff, 'web')->get(route('staff.index', $restaurant->slug))->assertNotFound();
        $this->get(route('staff.index', $other->slug))->assertOk();
    }

    private function member(Restaurant $restaurant, RestaurantRole $role): User
    {
        $user = User::factory()->create();
        $restaurant->users()->attach($user, ['role' => $role->value]);

        return $user;
    }

    private function invitationUrl(string $email): string
    {
        $notifications = Notification::sent(new AnonymousNotifiable, RestaurantStaffInvitation::class,
            fn (RestaurantStaffInvitation $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === $email,
        );

        $this->assertNotEmpty($notifications);

        return $notifications->last()->url;
    }
}
