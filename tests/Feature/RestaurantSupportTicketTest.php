<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantSupportTicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_restaurant_member_can_open_ticket_and_platform_admin_can_resolve_the_conversation(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $restaurantUser = $this->member($restaurant);

        $this->actingAs($restaurantUser, 'web')->get(route('support.restaurant.index', $restaurant->slug))
            ->assertOk()->assertSee('Open a support request')->assertSee('Your requests')->assertSee('Support');

        $this->post(route('support.restaurant.store', $restaurant->slug), [
            'subject' => 'QR code question',
            'message' => 'Our table card opens the old menu.',
        ])->assertRedirect();

        $ticket = SupportTicket::query()->sole();
        $this->assertSame('open', $ticket->status);
        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->id,
            'author_id' => $restaurantUser->id,
            'author_type' => 'restaurant',
            'body' => 'Our table card opens the old menu.',
        ]);

        $lastActivityAt = $ticket->fresh()->updated_at;
        $this->travelTo($lastActivityAt);
        $this->post(route('support.restaurant.reply', [$restaurant->slug, $ticket->id]), [
            'message' => 'It happens on both of our printed cards.',
        ])->assertRedirect(route('support.restaurant.show', [$restaurant->slug, $ticket->id]));
        $this->assertTrue($ticket->fresh()->updated_at->greaterThan($lastActivityAt));
        $this->travelBack();
        $this->assertSame(2, $ticket->messages()->count());

        $admin = $this->platformAdmin();
        $this->actingAs($admin, 'platform')->get(route('support.platform.index'))
            ->assertOk()->assertSee('Support inbox')->assertSee('Harbor Table')->assertSee('QR code question')->assertSee('Support tickets');
        $this->get(route('support.platform.show', $ticket->id))
            ->assertOk()->assertSee('Our table card opens the old menu.')
            ->assertSee('It happens on both of our printed cards.')
            ->assertSee('Back to support inbox');

        $this->post(route('support.platform.reply', $ticket->id), [
            'message' => 'We corrected the QR destination. Please rescan the cards.',
            'status' => 'resolved',
        ])->assertRedirect(route('support.platform.show', $ticket->id));

        $this->assertSame('resolved', $ticket->fresh()->status);
        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->id,
            'author_id' => $admin->id,
            'author_type' => 'platform',
            'body' => 'We corrected the QR destination. Please rescan the cards.',
        ]);
        $this->actingAs($restaurantUser, 'web')->get(route('support.restaurant.show', [$restaurant->slug, $ticket->id]))
            ->assertOk()->assertSee('We corrected the QR destination. Please rescan the cards.')
            ->assertSee('resolved')->assertSee('Back to support requests');
    }

    public function test_restaurant_ticket_access_and_replies_are_scoped_to_membership(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $otherRestaurant = Restaurant::create(['name' => 'Maple Kitchen', 'slug' => 'maple-kitchen']);
        $owner = $this->member($restaurant);
        $otherMember = $this->member($otherRestaurant);
        $ticket = SupportTicket::query()->create([
            'restaurant_id' => $restaurant->id,
            'created_by' => $owner->id,
            'subject' => 'Private question',
        ]);
        $ticket->messages()->create([
            'author_id' => $owner->id,
            'author_type' => 'restaurant',
            'body' => 'Only Harbor Table should see this.',
        ]);

        $this->actingAs($otherMember, 'web')
            ->get(route('support.restaurant.index', $restaurant->slug))->assertNotFound();
        $this->get(route('support.restaurant.show', [$otherRestaurant->slug, $ticket->id]))->assertNotFound();
        $this->post(route('support.restaurant.reply', [$otherRestaurant->slug, $ticket->id]), ['message' => 'Cross-tenant reply'])
            ->assertNotFound();
        $this->assertSame(1, $ticket->messages()->count());

        $nonMember = User::factory()->create();
        $this->actingAs($nonMember, 'web')->get(route('support.restaurant.index', $restaurant->slug))->assertNotFound();
    }

    public function test_only_platform_admin_can_review_or_mutate_support_tickets(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $owner = $this->member($restaurant);
        $ticket = SupportTicket::query()->create([
            'restaurant_id' => $restaurant->id,
            'created_by' => $owner->id,
            'subject' => 'Need help',
        ]);
        $ticket->messages()->create([
            'author_id' => $owner->id,
            'author_type' => 'restaurant',
            'body' => 'Please help.',
        ]);

        $ordinaryUser = User::factory()->create();
        $this->actingAs($ordinaryUser, 'platform')
            ->get(route('support.platform.index'))->assertForbidden();
        $this->post(route('support.platform.reply', $ticket->id), [
            'message' => 'Unauthorized reply',
            'status' => 'resolved',
        ])->assertForbidden();
        $this->assertSame('open', $ticket->fresh()->status);
        $this->assertSame(1, $ticket->messages()->count());
    }

    public function test_platform_support_inbox_obeys_the_configured_mfa_requirement(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        config()->set('platform.mfa_required', true);

        $this->actingAs($admin, 'platform')
            ->get(route('support.platform.index'))
            ->assertRedirect('/platform/multi-factor-authentication/set-up');
    }

    public function test_support_ticket_inputs_are_validated_and_resolved_tickets_reopen_on_restaurant_reply(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $owner = $this->member($restaurant);

        $this->actingAs($owner, 'web')->post(route('support.restaurant.store', $restaurant->slug), [
            'subject' => str_repeat('x', 161),
            'message' => '',
        ])->assertSessionHasErrors(['subject', 'message']);
        $this->post(route('support.restaurant.store', $restaurant->slug), [
            'subject' => " \t ",
            'message' => " \n\t ",
        ])->assertSessionHasErrors(['subject', 'message']);
        $this->post(route('support.restaurant.store', $restaurant->slug), [
            'subject' => ['not', 'a', 'string'],
            'message' => ['not', 'a', 'string'],
        ])->assertSessionHasErrors(['subject', 'message']);
        $this->assertDatabaseCount('support_tickets', 0);

        $ticket = SupportTicket::query()->create([
            'restaurant_id' => $restaurant->id,
            'created_by' => $owner->id,
            'subject' => 'Resolved issue',
            'status' => 'resolved',
        ]);
        $ticket->messages()->create([
            'author_id' => $owner->id,
            'author_type' => 'restaurant',
            'body' => 'Original request.',
        ]);

        $lastActivityAt = $ticket->fresh()->updated_at;
        $this->travelTo($lastActivityAt);
        $this->post(route('support.restaurant.reply', [$restaurant->slug, $ticket->id]), ['message' => 'It is still happening.'])
            ->assertRedirect();
        $this->assertSame('open', $ticket->fresh()->status);
        $this->assertTrue($ticket->fresh()->updated_at->greaterThan($lastActivityAt));
        $this->travelBack();
        $this->assertSame(2, SupportTicketMessage::query()->where('support_ticket_id', $ticket->id)->count());
    }

    private function member(Restaurant $restaurant): User
    {
        $user = User::factory()->create();
        $restaurant->users()->attach($user, ['role' => RestaurantRole::Owner->value]);

        return $user;
    }

    private function platformAdmin(): User
    {
        return User::factory()->create(['is_platform_admin' => true]);
    }
}
