<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantPageType;
use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\RestaurantSitePage;
use App\Models\RestaurantSiteProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantWebsiteSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_edit_profile_with_opening_hours_and_guest_contact_details(): void
    {
        $owner = User::factory()->create();
        $restaurant = $this->restaurantWithMember($owner, RestaurantRole::Owner, 'first');
        $other = $this->restaurantWithMember(User::factory()->create(), RestaurantRole::Owner, 'second');

        $input = [
            'restaurant_id' => $other->id,
            'intro' => 'Fresh local cooking',
            'address' => '10 Market Road',
            'phone' => '+91 (123) 456-7890',
            'whatsapp' => '+911234567890',
            'email' => 'hello@example.test',
            'map_url' => 'https://example.test/directions',
            'reservation_url' => 'https://example.test/book',
            'opening_hours' => [
                'monday' => ['opens' => '17:00', 'closes' => '01:00'],
                'tuesday' => ['opens' => '', 'closes' => ''],
            ],
            'social_links' => ['instagram' => 'https://example.test/photos', 'facebook' => ''],
            'cuisines' => 'Indian, Italian, Indian',
            'amenities' => 'Parking, Terrace',
            'payment_methods' => 'Card, Cash',
        ];

        $this->actingAs($owner)->get(route('website.index', $restaurant->slug))
            ->assertOk()->assertSee('Restaurant profile')->assertSee('Website pages');
        $this->put(route('website.profile', $restaurant->slug), $input)
            ->assertRedirectToRoute('website.index', $restaurant->slug)
            ->assertSessionHasNoErrors();

        $profile = RestaurantSiteProfile::sole();
        $this->assertSame($restaurant->id, $profile->restaurant_id);
        $this->assertSame('Fresh local cooking', $profile->intro);
        $this->assertSame('+91 (123) 456-7890', $profile->phone);
        $this->assertSame(['monday' => ['opens' => '17:00', 'closes' => '01:00']], $profile->opening_hours);
        $this->assertSame(['instagram' => 'https://example.test/photos'], $profile->social_links);
        $this->assertSame(['Indian', 'Italian'], $profile->cuisines);
        $this->assertSame(['Parking', 'Terrace'], $profile->amenities);
        $this->assertSame(['Card', 'Cash'], $profile->payment_methods);
        $this->assertDatabaseHas('restaurant_audit_entries', [
            'restaurant_id' => $restaurant->id,
            'actor_id' => $owner->id,
            'action' => 'website.profile.updated',
        ]);
        $this->assertNull($restaurant->fresh()->published_at);
    }

    public function test_manager_can_enable_reorder_and_hide_a_fixed_page_without_allowing_html(): void
    {
        $manager = User::factory()->create();
        $restaurant = $this->restaurantWithMember($manager, RestaurantRole::Manager);
        $route = route('website.page', [$restaurant->slug, RestaurantPageType::About->value]);

        $this->actingAs($manager)->put($route, [
            'title' => 'Our story',
            'body' => '<script>alert("example")</script>',
            'enabled' => '1',
            'position' => '4',
        ])->assertRedirectToRoute('website.index', $restaurant->slug)->assertSessionHasNoErrors();
        $page = RestaurantSitePage::sole();
        $this->assertSame(RestaurantPageType::About, $page->type);
        $this->assertTrue($page->enabled);
        $this->assertSame(4, $page->position);
        $this->assertSame('Our story', $page->title);

        $this->get(route('website.index', $restaurant->slug))->assertOk()
            ->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert("example")</script>', false);

        $this->put($route, ['enabled' => '0', 'position' => '6'])->assertSessionHasNoErrors();
        $this->assertFalse($page->fresh()->enabled);
        $this->assertSame(6, $page->fresh()->position);
        $this->assertDatabaseCount('restaurant_site_pages', 1);

        $this->put(route('website.page', [$restaurant->slug, 'unregistered']), [
            'title' => 'Extra page', 'enabled' => '1', 'position' => '1',
        ])->assertNotFound();
    }

    public function test_profile_rejects_unsafe_urls_unknown_keys_and_incomplete_hours(): void
    {
        $owner = User::factory()->create();
        $restaurant = $this->restaurantWithMember($owner, RestaurantRole::Owner);
        $index = route('website.index', $restaurant->slug);

        $this->actingAs($owner)->from($index)->put(route('website.profile', $restaurant->slug), [
            'intro' => ['invalid scalar'],
            'phone' => '+1 ( )-',
            'map_url' => 'javascript:alert(1)',
            'reservation_url' => 'file:///somefile',
            'opening_hours' => ['monday' => ['opens' => '18:00']],
            'social_links' => ['instagram' => 'data:text/html,example', 'unsupported' => 'https://example.test'],
        ])->assertRedirect($index)->assertSessionHasErrors([
            'intro', 'phone', 'map_url', 'reservation_url', 'opening_hours.monday.closes',
            'social_links', 'social_links.instagram',
        ], null, 'profile');

        $this->get($index)->assertOk();
        $this->assertDatabaseCount('restaurant_site_profiles', 0);
    }

    public function test_website_settings_respect_tenant_boundaries_and_appearance_roles(): void
    {
        $owner = User::factory()->create();
        $editor = User::factory()->create();
        $other = User::factory()->create();
        $first = $this->restaurantWithMember($owner, RestaurantRole::Owner, 'first');
        $first->users()->attach($editor, ['role' => RestaurantRole::MenuEditor->value]);
        $second = $this->restaurantWithMember($other, RestaurantRole::Owner, 'second');
        $profile = RestaurantSiteProfile::factory()->for($second)->create();
        $page = RestaurantSitePage::factory()->for($second)->create();

        $this->actingAs($editor)->get(route('website.index', $first->slug))->assertForbidden();
        $this->put(route('website.profile', $first->slug), ['intro' => 'Cannot change'])->assertForbidden();
        $this->put(route('website.page', [$first->slug, 'about']), ['enabled' => 1, 'position' => 1])->assertForbidden();

        $this->actingAs($owner)->get(route('website.index', $second->slug))->assertNotFound();
        $this->put(route('website.profile', $second->slug), ['intro' => 'Cannot change'])->assertNotFound();
        $this->put(route('website.page', [$second->slug, 'about']), ['enabled' => 0, 'position' => 1])->assertNotFound();

        $this->assertSame($profile->intro, $profile->fresh()->intro);
        $this->assertTrue($page->fresh()->enabled);
    }

    private function restaurantWithMember(User $member, RestaurantRole $role, string $slug = 'tableleaf-cafe'): Restaurant
    {
        $restaurant = Restaurant::create(['name' => 'Tableleaf Cafe', 'slug' => $slug]);
        $restaurant->users()->attach($member, ['role' => $role->value]);

        return $restaurant;
    }
}
