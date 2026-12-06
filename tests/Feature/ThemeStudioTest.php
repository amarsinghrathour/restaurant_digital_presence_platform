<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\ThemePublication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeStudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_preview_renders_unsaved_theme_without_writing_or_publishing_it(): void
    {
        [$owner, $restaurant] = $this->studioTenant();
        $this->actingAs($owner)->get(route('theme-studio.index', $restaurant->slug))->assertOk()
            ->assertSee('Theme studio')->assertSee('Restaurant home preview');
        $preview = route('theme-studio.preview', $restaurant->slug);
        $this->post($preview, [
            'preset' => 'modern', 'accent' => '#123456', 'layout' => 'list',
            'description' => 'Preview-only introduction',
        ])->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('#123456')->assertSee('Preview-only introduction');
        $this->assertSame(0, (int) $restaurant->fresh()->theme_revision);
        $this->assertNull($restaurant->fresh()->theme_draft);
        $this->assertNull($restaurant->fresh()->theme_published);
        $this->get(route('menu.show', $restaurant->slug))->assertNotFound();
        $this->get($preview)->assertMethodNotAllowed();
    }

    public function test_preview_validation_returns_private_frame_errors_without_old_form_state(): void
    {
        [$owner, $restaurant] = $this->studioTenant();
        $this->actingAs($owner)->post(route('theme-studio.preview', $restaurant->slug), [
            'preset' => 'modern', 'text' => '#ffffff',
        ])->assertUnprocessable()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Check the theme settings')->assertSee('Text must contrast')
            ->assertSessionHasNoErrors();
    }

    public function test_draft_publish_stale_conflict_and_history_rollback_keep_public_state_consistent(): void
    {
        [$owner, $restaurant] = $this->studioTenant();
        $index = route('theme-studio.index', $restaurant->slug);
        $save = route('theme-studio.save', $restaurant->slug);
        $public = route('menu.show', $restaurant->slug);

        $this->actingAs($owner)->post($save, [
            'preset' => 'modern', 'accent' => '#123456', 'revision' => 0, 'intent' => 'draft',
        ])->assertRedirect($index);
        $this->get($public)->assertNotFound();
        $this->post($save, [
            'preset' => 'modern', 'accent' => '#123456', 'show_prices' => '0',
            'revision' => 1, 'intent' => 'publish',
        ])->assertRedirect($index);
        $first = ThemePublication::where('restaurant_id', $restaurant->id)->firstOrFail();
        $this->get($public)->assertOk()->assertSee('#123456');
        $this->get($index)->assertOk()->assertSee('value="0" selected', false);
        $this->post($save, [
            'preset' => 'bistro', 'accent' => '#543210', 'revision' => 1, 'intent' => 'publish',
        ])->assertConflict();
        $this->get($public)->assertSee('#123456')->assertDontSee('#543210');
        $this->post($save, [
            'preset' => 'bistro', 'accent' => '#543210', 'revision' => 2, 'intent' => 'publish',
        ])->assertRedirect($index);
        $this->get($public)->assertSee('#543210');

        $this->post(route('theme-studio.rollback', [$restaurant->slug, $first->id]), [
            'revision' => 3,
        ])->assertRedirect($index);
        $this->get($public)->assertSee('#123456')->assertDontSee('#543210');
        $this->get($index)->assertOk()->assertSee('Published history')->assertSee('Restored from history');
        $this->assertDatabaseHas('theme_publications', [
            'restaurant_id' => $restaurant->id, 'revision' => 4, 'restored_from_id' => $first->id,
        ]);
    }

    public function test_studio_requires_restaurant_appearance_permission(): void
    {
        [$owner, $restaurant] = $this->studioTenant();
        $viewer = User::factory()->create();
        $restaurant->users()->attach($viewer, ['role' => 'viewer']);
        [, $elsewhere] = $this->studioTenant('elsewhere');
        $preview = route('theme-studio.preview', $restaurant->slug);

        $this->post($preview, ['preset' => 'modern'])->assertRedirect('/app/login');
        $this->actingAs($viewer)->post($preview, ['preset' => 'modern'])->assertForbidden();
        $this->actingAs($owner)->post(route('theme-studio.preview', $elsewhere->slug), [
            'preset' => 'modern',
        ])->assertNotFound();
    }

    private function studioTenant(string $slug = 'harbor'): array
    {
        $owner = User::factory()->create();
        $restaurant = Restaurant::create(['name' => 'Harbor', 'slug' => $slug]);
        $restaurant->users()->attach($owner, ['role' => 'owner']);

        return [$owner, $restaurant];
    }
}
