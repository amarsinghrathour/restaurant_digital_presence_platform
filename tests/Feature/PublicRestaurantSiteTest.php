<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\RestaurantSiteImage;
use App\Models\RestaurantSitePage;
use App\Models\RestaurantSiteProfile;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicRestaurantSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_renders_brand_and_safe_restaurant_metadata_on_the_configured_origin(): void
    {
        config([
            'app.url' => 'https://menus.example',
            'app.trusted_hosts' => ['untrusted-host.example'],
        ]);
        $restaurant = Restaurant::create([
            'name' => 'Harbor & Pine',
            'slug' => 'harbor-pine',
            'published_at' => now(),
        ]);
        RestaurantSiteProfile::forceCreate([
            'restaurant_id' => $restaurant->id,
            'intro' => 'A small dining room by the harbor. </script>',
            'address' => '1 Harbor Street',
            'phone' => '+1 555 123-4567',
            'email' => 'dine@example.com',
            'map_url' => 'https://map.example/harbor',
            'cuisines' => ['Seafood', 'Local'],
            'opening_hours' => ['monday' => ['opens' => '12:00', 'closes' => '22:00']],
        ]);

        $response = $this->get('https://untrusted-host.example/r/harbor-pine')
            ->assertOk()
            ->assertSee('Explore the menu')
            ->assertSee('https://menus.example/r/harbor-pine', false)
            ->assertSee('tel:+15551234567', false)
            ->assertSee('&lt;/script&gt;', false);

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $this->assertSame('https://menus.example/r/harbor-pine', $xpath->evaluate('string(//link[@rel="canonical"]/@href)'));
        $structured = json_decode($xpath->evaluate('string(//script[@type="application/ld+json"])'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('Restaurant', $structured['@type']);
        $this->assertSame('https://menus.example/r/harbor-pine/menu', $structured['hasMenu']);
        $this->assertSame('A small dining room by the harbor. </script>', $structured['description']);
        $this->assertSame('https://schema.org/Monday', $structured['openingHoursSpecification'][0]['dayOfWeek']);
    }

    public function test_enabled_pages_are_scoped_and_ordered_while_disabled_pages_and_drafts_stay_private(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor', 'slug' => 'harbor', 'published_at' => now()]);
        $other = Restaurant::create(['name' => 'Other', 'slug' => 'other', 'published_at' => now()]);
        $draft = Restaurant::create(['name' => 'Draft', 'slug' => 'draft']);
        $this->sitePage($restaurant, 'about', 'Our Story', position: 8, body: '<b>Restaurant story</b>');
        $this->sitePage($restaurant, 'hours', 'Opening Hours', position: 1);
        $this->sitePage($restaurant, 'offers', 'Unpublished Offers', enabled: false);
        $this->sitePage($other, 'contact', 'Other Contact');
        $this->sitePage($draft, 'about', 'Draft Story');

        $this->get('/r/harbor')->assertOk()->assertSeeInOrder(['Opening Hours', 'Our Story'])
            ->assertDontSee('Unpublished Offers')->assertDontSee('Other Contact');
        $this->get('/r/harbor/about')->assertOk()->assertSee('Our Story · Harbor')
            ->assertSee('&lt;b&gt;Restaurant story&lt;/b&gt;', false)->assertDontSee('<b>Restaurant story</b>', false);
        foreach (['/r/harbor/contact', '/r/harbor/offers', '/r/harbor/arbitrary', '/r/draft', '/r/draft/about', '/r/draft/sitemap.xml'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_sitemap_lists_only_the_restaurants_public_pages_and_enabled_alternate_menus(): void
    {
        config(['app.url' => 'https://menus.example']);
        $restaurant = Restaurant::create(['name' => 'Harbor', 'slug' => 'harbor', 'published_at' => now()]);
        $other = Restaurant::create(['name' => 'Other', 'slug' => 'other', 'published_at' => now()]);
        $this->sitePage($restaurant, 'contact', 'Contact');
        $this->sitePage($restaurant, 'gallery', 'Hidden Gallery', enabled: false);
        $this->sitePage($other, 'about', 'Other Story');
        $restaurant->menus()->create(['name' => 'Brunch', 'slug' => 'brunch', 'enabled' => true]);
        $restaurant->menus()->create(['name' => 'Seasonal', 'slug' => 'seasonal', 'enabled' => false]);

        $response = $this->get('/r/harbor/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($response->getContent()));
        $locs = [];
        foreach ($document->getElementsByTagName('loc') as $loc) {
            $locs[] = $loc->textContent;
        }
        $this->assertSame([
            'https://menus.example/r/harbor',
            'https://menus.example/r/harbor/menu',
            'https://menus.example/r/harbor/contact',
            'https://menus.example/r/harbor/menus/brunch',
        ], $locs);
    }

    public function test_home_shows_eligible_featured_dishes_and_local_overnight_hours(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 01:00', 'Asia/Kolkata'));
        $restaurant = Restaurant::create(['name' => 'Harbor', 'slug' => 'harbor', 'published_at' => now()]);
        RestaurantSiteProfile::factory()->create([
            'restaurant_id' => $restaurant->id,
            'opening_hours' => ['monday' => ['opens' => '19:00', 'closes' => '02:00']],
        ]);
        $category = $restaurant->categories()->create(['name' => 'Plates']);
        $hidden = $restaurant->categories()->create(['name' => 'Hidden', 'enabled' => false]);
        $dish = $restaurant->items()->create([
            'menu_category_id' => $category->id,
            'name' => 'Grilled fish',
            'price_minor' => 2200,
            'available' => true,
            'featured' => true,
        ]);
        $restaurant->items()->create([
            'menu_category_id' => $hidden->id,
            'name' => 'Hidden special',
            'price_minor' => 2200,
            'available' => true,
            'featured' => true,
        ]);
        $restaurant->items()->create([
            'menu_category_id' => $category->id,
            'name' => 'Sold out special',
            'price_minor' => 2200,
            'available' => false,
            'featured' => true,
        ]);
        $image = RestaurantSiteImage::factory()->forRestaurant($restaurant)->create([
            'kind' => 'dish', 'menu_item_id' => $dish->id, 'alt' => 'Grilled fish on a plate',
        ]);

        $this->get('/r/harbor')->assertOk()->assertSee('Open now')->assertSee('Grilled fish')
            ->assertSee(route('menu.dish', [$restaurant->slug, $dish->public_id]), false)
            ->assertSee($image->publicUrl($restaurant), false)
            ->assertDontSee('Hidden special')->assertDontSee('Sold out special');

        $this->travel(1)->hour();
        $this->get('/r/harbor')->assertOk()->assertSee('Currently closed');
    }

    public function test_public_menu_uses_responsive_category_cards_that_jump_to_their_menu_section(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor', 'slug' => 'harbor', 'published_at' => now()]);
        $category = $restaurant->categories()->create([
            'name' => 'Main courses',
            'description' => 'Hearty plates for every craving',
        ]);
        $restaurant->items()->create([
            'menu_category_id' => $category->id,
            'name' => 'Grilled fish',
            'price_minor' => 2200,
            'available' => true,
        ]);

        $this->get('/r/harbor/menu')->assertOk()
            ->assertSee('category-card')
            ->assertSee('#category-'.$category->id, false)
            ->assertSee('Main courses')
            ->assertSee('Hearty plates for every craving')
            ->assertSee('1 dish')
            ->assertSee('Grilled fish')
            ->assertSee('Add to My Order')
            ->assertSee('data-order-dialog', false)
            ->assertSee('class="menu-layout', false)
            ->assertSee('class="menu-order-panel"', false)
            ->assertSee('Show to my waiter')
            ->assertSee('js/menu-order-reminder.js', false)
            ->assertSee('show it to your waiter');
    }

    public function test_guest_ordering_requires_an_active_managed_table_and_preserves_its_context(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor', 'slug' => 'harbor', 'published_at' => now()]);
        $table = $restaurant->tables()->create(['name' => 'Patio 4']);
        $snapshot = $restaurant->planSnapshot();
        $snapshot['features']['table_management'] = true;
        $snapshot['features']['guest_ordering'] = true;
        $restaurant->forceFill([
            'restaurant_plan_snapshot' => $snapshot,
            'feature_preferences' => ['table_management' => true, 'guest_ordering' => true],
        ])->save();
        $category = $restaurant->categories()->create(['name' => 'Plates']);
        $dish = $restaurant->items()->create([
            'menu_category_id' => $category->id,
            'name' => 'Grilled fish',
            'price_minor' => 2200,
        ]);

        $this->get('/r/harbor/menu')->assertOk()
            ->assertSee('Which table are you at?')
            ->assertSee('Patio 4')
            ->assertDontSee('Ordering for <strong>Patio 4</strong>', false);

        $this->get('/r/harbor/menu?table_key='.$table->public_key)->assertOk()
            ->assertSee('Ordering for <strong>Patio 4</strong>', false)
            ->assertSee('table_key='.$table->public_key, false)
            ->assertSee(route('menu.dish', [$restaurant->slug, $dish->public_id]).'?table_key='.$table->public_key, false);
        $this->get(route('menu.dish', [$restaurant->slug, $dish->public_id]).'?table_key='.$table->public_key)
            ->assertOk()->assertSee('/r/harbor/menu?table_key='.$table->public_key, false);

        $table->update(['active' => false]);
        $this->get('/r/harbor/menu?table_key='.$table->public_key)->assertOk()
            ->assertSee('Which table are you at?')
            ->assertDontSee('Ordering for <strong>Patio 4</strong>', false);
    }

    public function test_about_page_uses_a_shared_story_values_and_visit_layout_for_restaurants(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor', 'slug' => 'harbor', 'published_at' => now()]);
        $this->sitePage($restaurant, 'about', 'A little about Harbor', body: 'Food made slowly and shared generously.');
        RestaurantSiteProfile::forceCreate([
            'restaurant_id' => $restaurant->id,
            'address' => '1 Harbor Street',
            'map_url' => 'https://maps.example/harbor',
            'opening_hours' => ['monday' => ['opens' => '12:00', 'closes' => '22:00']],
        ]);

        $this->get('/r/harbor/about')->assertOk()
            ->assertSee('site-about-intro', false)
            ->assertSee('A little about Harbor')
            ->assertSee('Food made slowly and shared generously.')
            ->assertSee('Our ingredients')
            ->assertSee('In the kitchen')
            ->assertSee('At the table')
            ->assertSee('Visit Harbor')
            ->assertSee('Get directions')
            ->assertSee('Browse menu')
            ->assertSee('aria-label="Quick restaurant links"', false)
            ->assertSee('>About</a>', false);
    }

    public function test_sample_content_is_available_on_the_demo_site_but_not_other_public_restaurants(): void
    {
        Restaurant::create(['name' => 'Tableleaf Demo', 'slug' => 'tableleaf-demo', 'published_at' => now()]);
        Restaurant::create(['name' => 'Harbor', 'slug' => 'harbor', 'published_at' => now()]);

        $this->get('/r/tableleaf-demo')->assertOk()
            ->assertSee('Tandoor &amp; Grill', false)
            ->assertSee('Tandoori Lamb Chops')
            ->assertSee('data-demo-fallback-image', false);
        $this->get('/r/tableleaf-demo/menu')->assertOk()
            ->assertSee('Signature Curries')
            ->assertSee('Heirloom Burrata Chaat');
        $this->get('/r/harbor')->assertOk()
            ->assertDontSee('Tandoor &amp; Grill', false)
            ->assertDontSee('Tandoori Lamb Chops')
            ->assertDontSee('data-demo-fallback-image', false);
    }

    public function test_public_menu_renders_the_selected_dish_and_category_card_variants(): void
    {
        Restaurant::create([
            'name' => 'Tableleaf Demo',
            'slug' => 'tableleaf-demo',
            'published_at' => now(),
            'theme_published' => [
                'version' => 2,
                'preset' => 'limestone',
                'category_style' => 'compact',
                'dish_style' => 'minimal',
            ],
        ]);

        $this->get('/r/tableleaf-demo/menu')->assertOk()
            ->assertSee('data-theme-category-style="compact"', false)
            ->assertSee('data-theme-dish-style="minimal"', false)
            ->assertSee('category-style-compact', false)
            ->assertSee('dish-style-minimal', false);
    }

    private function sitePage(
        Restaurant $restaurant,
        string $type,
        string $title,
        int $position = 0,
        bool $enabled = true,
        ?string $body = null,
    ): void {
        RestaurantSitePage::forceCreate([
            'restaurant_id' => $restaurant->id,
            'type' => $type,
            'title' => $title,
            'position' => $position,
            'enabled' => $enabled,
            'body' => $body,
        ]);
    }
}
