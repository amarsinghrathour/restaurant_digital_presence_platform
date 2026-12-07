<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Restaurant;
use App\Models\RestaurantSiteImage;
use App\Models\RestaurantSitePage;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestThemeRenderingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_pages_share_the_published_theme_and_hide_configured_content(): void
    {
        $restaurant = $this->restaurant([
            'version' => 2,
            'preset' => 'luxury',
            'accent' => '#ffffff',
            'navigation' => 'hidden',
            'show_logo' => false,
            'show_images' => false,
            'show_prices' => false,
            'show_descriptions' => false,
            'show_labels' => false,
        ]);
        $dish = $this->dish($restaurant);
        MenuItemVariant::forceCreate([
            'restaurant_id' => $restaurant->id, 'menu_item_id' => $dish->id, 'name' => 'Large serving', 'price_minor' => 31750,
        ]);
        $logo = RestaurantSiteImage::factory()->forRestaurant($restaurant)->create(['kind' => 'logo']);
        $cover = RestaurantSiteImage::factory()->forRestaurant($restaurant)->create(['kind' => 'cover']);
        $dishImage = RestaurantSiteImage::factory()->forRestaurant($restaurant)->create([
            'kind' => 'dish', 'menu_item_id' => $dish->id,
        ]);
        $galleryImage = RestaurantSiteImage::factory()->forRestaurant($restaurant)->create(['kind' => 'gallery']);
        RestaurantSitePage::forceCreate([
            'restaurant_id' => $restaurant->id, 'type' => 'gallery', 'title' => 'Gallery', 'enabled' => true, 'position' => 0,
        ]);

        foreach ([
            route('site.home', $restaurant->slug),
            route('menu.show', $restaurant->slug),
            route('menu.dish', [$restaurant->slug, $dish->public_id]),
            route('site.page', [$restaurant->slug, 'gallery']),
        ] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('data-theme-heading="editorial"', false)
                ->assertSee('data-theme-header="cover"', false)
                ->assertSee('data-theme-radius="square"', false)
                ->assertSee('data-theme-navigation="hidden"', false)
                ->assertSee('--accent-ink: #000000', false)
                ->assertDontSee($logo->publicUrl($restaurant))
                ->assertDontSee($cover->publicUrl($restaurant))
                ->assertDontSee($dishImage->publicUrl($restaurant))
                ->assertDontSee($galleryImage->publicUrl($restaurant))
                ->assertDontSee('₹240.05')
                ->assertDontSee('₹317.50')
                ->assertDontSee('Smoked truffle toast description')
                ->assertDontSee('Kitchen signature label');
        }

        $this->get(route('menu.show', $restaurant->slug))
            ->assertSee('class="dish-grid dish-list"', false)
            ->assertDontSee('aria-label="Menu categories"', false)
            ->assertDontSee('name="food"', false)
            ->assertSee('Large serving')
            ->assertSee('Peanuts');

        $this->get(route('menu.show', ['slug' => $restaurant->slug, 'q' => 'Kitchen signature label']))
            ->assertSee('No dishes match your filters.');
    }

    public function test_legacy_theme_preserves_classic_header_and_visible_menu_content(): void
    {
        $restaurant = $this->restaurant(['version' => 1, 'preset' => 'luxury', 'accent' => '#7d3456']);
        $dish = $this->dish($restaurant);
        $logo = RestaurantSiteImage::factory()->forRestaurant($restaurant)->create(['kind' => 'logo']);
        $dishImage = RestaurantSiteImage::factory()->forRestaurant($restaurant)->create([
            'kind' => 'dish', 'menu_item_id' => $dish->id,
        ]);

        $this->get(route('menu.show', $restaurant->slug))
            ->assertOk()
            ->assertSee('data-theme-header="classic"', false)
            ->assertSee('data-theme-navigation="tabs"', false)
            ->assertSee('--accent: #7d3456', false)
            ->assertSee($logo->publicUrl($restaurant))
            ->assertSee($dishImage->publicUrl($restaurant))
            ->assertSee('₹240.05')
            ->assertSee('Smoked truffle toast description')
            ->assertSee('Kitchen signature label')
            ->assertSee('aria-label="Menu categories"', false);
    }

    public function test_private_preview_renders_the_same_menu_without_outbound_navigation_or_indexing(): void
    {
        $restaurant = $this->restaurant([], published: false);
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => 'owner']);
        $dish = $this->dish($restaurant);
        $cover = RestaurantSiteImage::factory()->forRestaurant($restaurant)->create(['kind' => 'cover']);
        $dishImage = RestaurantSiteImage::factory()->forRestaurant($restaurant)->create([
            'kind' => 'dish', 'menu_item_id' => $dish->id,
        ]);

        $response = $this->actingAs($owner)->post(route('theme-studio.preview', $restaurant->slug), [
            'preset' => 'garden',
            'navigation' => 'compact',
        ])->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Theme preview')
            ->assertSee('data-theme-navigation="compact"', false)
            ->assertSee('site-home-cover')
            ->assertSee(route('site.media.preview', [$restaurant->slug, $cover->key]), false)
            ->assertSee(route('site.media.preview', [$restaurant->slug, $dishImage->key]), false)
            ->assertDontSee($cover->publicUrl($restaurant))
            ->assertDontSee($dishImage->publicUrl($restaurant));

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $this->assertSame(0.0, $xpath->evaluate('count(//a[@href and not(starts-with(@href, "#"))])'));
        $this->assertSame(0.0, $xpath->evaluate('count(//link[@rel="canonical"]|//script[@type="application/ld+json"])'));
        $this->assertSame('noindex, nofollow', $xpath->evaluate('string(//meta[@name="robots"]/@content)'));
        $this->get(route('menu.show', $restaurant->slug))->assertNotFound();
    }

    public function test_empty_theme_preview_uses_the_supplied_sample_content_and_exposes_catalog_variants(): void
    {
        $restaurant = $this->restaurant([], published: false);
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => 'owner']);

        $this->actingAs($owner)->post(route('theme-studio.preview', $restaurant->slug), [
            'preset' => 'limestone',
            'category_style' => 'overlay',
            'dish_style' => 'row',
            'story_style' => 'banner',
            'brand_position' => 'centered',
            'footer_style' => 'compact',
        ])->assertOk()
            ->assertSee('data-theme-category-style="overlay"', false)
            ->assertSee('data-theme-dish-style="row"', false)
            ->assertSee('data-theme-story-style="banner"', false)
            ->assertSee('data-theme-brand-position="centered"', false)
            ->assertSee('data-theme-footer-style="compact"', false)
            ->assertSee('Tandoor &amp; Grill', false)
            ->assertSee('Signature Curries')
            ->assertSee('Tandoori Lamb Chops')
            ->assertSee('data-demo-fallback-image', false)
            ->assertSee('Sample content shown where restaurant details are missing');
    }

    public function test_theme_preview_renders_every_catalog_and_site_style_variant(): void
    {
        $restaurant = $this->restaurant([], published: false);
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => 'owner']);

        $this->actingAs($owner);

        foreach ([
            'category_style' => ['fade', 'overlay', 'compact'],
            'dish_style' => ['action', 'row', 'minimal'],
            'story_style' => ['banner', 'quote', 'feature'],
            'brand_position' => ['split', 'centered'],
            'footer_style' => ['hospitality', 'compact'],
        ] as $field => $variants) {
            foreach ($variants as $variant) {
                $this->post(route('theme-studio.preview', $restaurant->slug), [
                    'preset' => 'limestone',
                    $field => $variant,
                ])->assertOk()->assertSee('data-theme-'.str_replace('_', '-', $field).'="'.$variant.'"', false);
            }
        }
    }

    private function restaurant(array $theme, bool $published = true): Restaurant
    {
        return Restaurant::create([
            'name' => 'Green Room',
            'slug' => 'green-room',
            'theme_published' => $theme,
            'published_at' => $published ? now() : null,
        ]);
    }

    private function dish(Restaurant $restaurant): MenuItem
    {
        $category = $restaurant->categories()->create(['name' => 'Starters', 'description' => 'Starters description']);

        return $restaurant->items()->create([
            'menu_category_id' => $category->id,
            'name' => 'Truffle toast',
            'description' => 'Smoked truffle toast description',
            'price_minor' => 24005,
            'dietary_labels' => ['Kitchen signature label'],
            'allergens' => ['Peanuts'],
            'featured' => true,
        ]);
    }
}
