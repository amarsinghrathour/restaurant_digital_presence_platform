<?php

namespace Tests\Feature;

use App\Domain\Themes\MenuTheme;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantHomeSectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_and_legacy_theme_configurations_receive_the_studio_section_defaults(): void
    {
        $this->assertSame(MenuTheme::HOME_SECTIONS, MenuTheme::resolve(null)['home_sections']);
        $this->assertSame(MenuTheme::HOME_SECTIONS, MenuTheme::resolve([
            'version' => 1,
            'preset' => 'modern',
        ])['home_sections']);
        $this->assertSame('limestone', MenuTheme::resolve(null)['preset']);
    }

    public function test_home_section_configuration_rejects_unknown_and_duplicate_section_ids(): void
    {
        [$owner, $restaurant] = $this->tenant();
        $preview = route('theme-studio.preview', $restaurant->slug);

        $this->actingAs($owner)->get(route('theme-studio.index', $restaurant->slug))
            ->assertOk()
            ->assertSee('Kitchen craft')
            ->assertSee('name="home_sections[]" value="kitchen_craft"', false);

        $this->actingAs($owner)->post($preview, [
            'preset' => 'modern',
            'home_sections' => ['hero', 'unknown'],
        ])->assertUnprocessable();

        $this->post($preview, [
            'preset' => 'modern',
            'home_sections' => ['hero', 'hero'],
        ])->assertUnprocessable();

        $this->post($preview, [
            'preset' => 'modern',
            'home_sections_present' => '1',
        ])->assertUnprocessable();
    }

    public function test_preview_renders_selected_home_sections_in_order_without_changing_public_theme(): void
    {
        [$owner, $restaurant] = $this->tenant(published: true);
        $this->addFeaturedDish($restaurant);
        $originalTheme = ['version' => 2, 'preset' => 'modern'];
        $restaurant->update(['theme_published' => $originalTheme]);

        $this->actingAs($owner)->post(route('theme-studio.preview', $restaurant->slug), [
            'preset' => 'modern',
            'home_sections' => ['featured_dishes', 'kitchen_craft', 'hero'],
        ])->assertOk()
            ->assertSeeInOrder([
                'data-home-section="featured_dishes"',
                'data-home-section="kitchen_craft"',
                'data-home-section="hero"',
            ], false)
            ->assertDontSee('data-home-section="browse_categories"', false)
            ->assertDontSee('data-home-section="story"', false)
            ->assertDontSee('data-home-section="gallery"', false)
            ->assertDontSee('data-home-section="visit"', false);

        $publishedTheme = $restaurant->fresh()->theme_published;
        ksort($originalTheme);
        ksort($publishedTheme);

        $this->assertSame($originalTheme, $publishedTheme);
        $this->assertNull($restaurant->fresh()->theme_draft);
        $this->assertSame(0, (int) $restaurant->fresh()->theme_revision);
    }

    public function test_draft_section_order_stays_private_until_publish_then_updates_public_homepage(): void
    {
        [$owner, $restaurant] = $this->tenant(published: true);
        $this->addFeaturedDish($restaurant);
        $save = route('theme-studio.save', $restaurant->slug);
        $publicHome = route('site.home', $restaurant->slug);
        $sections = ['featured_dishes', 'hero'];

        $this->actingAs($owner)->post($save, [
            'preset' => 'modern',
            'home_sections' => $sections,
            'revision' => 0,
            'intent' => 'draft',
        ])->assertRedirect(route('theme-studio.index', $restaurant->slug));

        $this->assertSame($sections, $restaurant->fresh()->theme_draft['home_sections']);
        $this->get($publicHome)->assertOk()
            ->assertSeeInOrder([
                'data-home-section="hero"',
                'data-home-section="browse_categories"',
                'data-home-section="featured_dishes"',
            ], false);

        $this->post($save, [
            'preset' => 'modern',
            'home_sections' => $sections,
            'revision' => 1,
            'intent' => 'publish',
        ])->assertRedirect(route('theme-studio.index', $restaurant->slug));

        $this->assertSame($sections, $restaurant->fresh()->theme_published['home_sections']);
        $this->get($publicHome)->assertOk()
            ->assertSeeInOrder([
                'data-home-section="featured_dishes"',
                'data-home-section="hero"',
            ], false)
            ->assertDontSee('data-home-section="browse_categories"', false);
    }

    public function test_home_section_studio_and_mutations_require_tenant_appearance_access(): void
    {
        [$owner, $restaurant] = $this->tenant();
        [$otherOwner, $otherRestaurant] = $this->tenant('other-restaurant');
        $viewer = User::factory()->create();
        $restaurant->users()->attach($viewer, ['role' => 'viewer']);
        $studio = route('theme-studio.index', $restaurant->slug);
        $save = route('theme-studio.save', $restaurant->slug);

        $this->get($studio)->assertRedirect('/app/login');
        $this->actingAs($viewer)->get($studio)->assertForbidden();
        $this->post($save, [
            'preset' => 'modern',
            'home_sections' => ['hero'],
            'revision' => 0,
            'intent' => 'draft',
        ])->assertForbidden();
        $this->actingAs($owner)->get(route('theme-studio.index', $otherRestaurant->slug))->assertNotFound();
        $this->actingAs($otherOwner)->post($save, [
            'preset' => 'modern',
            'home_sections' => ['hero'],
            'revision' => 0,
            'intent' => 'publish',
        ])->assertNotFound();
    }

    /** @return array{User, Restaurant} */
    private function tenant(string $slug = 'harbor', bool $published = false): array
    {
        $owner = User::factory()->create();
        $restaurant = Restaurant::create([
            'name' => 'Harbor & Pine',
            'slug' => $slug,
            'published_at' => $published ? now() : null,
        ]);
        $restaurant->users()->attach($owner, ['role' => 'owner']);

        return [$owner, $restaurant];
    }

    private function addFeaturedDish(Restaurant $restaurant): void
    {
        $category = $restaurant->categories()->create(['name' => 'Small plates']);
        $restaurant->items()->create([
            'menu_category_id' => $category->id,
            'name' => 'Charred flatbread',
            'price_minor' => 1200,
            'available' => true,
            'featured' => true,
        ]);
    }
}
