<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Domain\Themes\ManageRestaurantTheme;
use App\Domain\Themes\MenuTheme;
use App\Models\Restaurant;
use App\Models\ThemePublication;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RestaurantThemePublicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_is_private_and_a_stale_revision_cannot_overwrite_changes(): void
    {
        [$restaurant, $owner] = $this->restaurantAndEditor();
        $studio = app(ManageRestaurantTheme::class);
        $published = $studio->publish($restaurant, $owner, 0, [
            'preset' => 'modern', 'description' => 'Published introduction',
        ]);
        $this->assertSame(1, (int) $published->theme_revision);

        $draft = $studio->saveDraft($restaurant, $owner, 1, [
            'preset' => 'garden', 'accent' => '#185A49', 'description' => 'Private introduction',
            'show_prices' => '0', 'radius' => null, 'restored_from_id' => 5,
        ]);

        $this->assertSame(2, (int) $draft->theme_revision);
        $this->assertEquals([
            'version' => 2, 'preset' => 'garden', 'accent' => '#185a49', 'show_prices' => false,
            'home_sections' => MenuTheme::HOME_SECTIONS,
            'description' => 'Private introduction',
        ], $draft->theme_draft);
        $this->assertEquals([
            'version' => 2, 'preset' => 'modern', 'home_sections' => MenuTheme::HOME_SECTIONS,
        ], $draft->theme_published);
        $this->assertSame('Published introduction', $draft->description);
        $this->assertDatabaseCount('theme_publications', 1);
        $this->assertDatabaseHas('restaurant_audit_entries', [
            'restaurant_id' => $restaurant->id, 'actor_id' => $owner->id, 'action' => 'theme.draft_saved',
        ]);

        try {
            $studio->publish($published, $owner, 1, ['preset' => 'bistro']);
            $this->fail('A stale theme must not be published.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertEquals($draft->theme_draft, $restaurant->refresh()->theme_draft);
        $this->assertSame(2, (int) $restaurant->theme_revision);
        $this->assertDatabaseCount('theme_publications', 1);
    }

    public function test_rollback_records_the_restored_publication_as_a_new_revision(): void
    {
        [$restaurant, $manager] = $this->restaurantAndEditor(RestaurantRole::Manager);
        $studio = app(ManageRestaurantTheme::class);
        $studio->publish($restaurant, $manager, 0, [
            'preset' => 'luxury', 'header_style' => 'cover', 'description' => 'First description',
        ]);
        $original = ThemePublication::sole();
        $studio->publish($restaurant, $manager, 1, ['preset' => 'coastal']);

        $restored = $studio->rollback($restaurant, $manager, 2, $original->id);

        $this->assertSame(3, (int) $restored->theme_revision);
        $this->assertSame($original->configuration, $restored->theme_published);
        $this->assertSame('First description', $restored->description);
        $this->assertSame('First description', $restored->theme_draft['description']);
        $this->assertDatabaseCount('theme_publications', 3);
        $publication = ThemePublication::where('restaurant_id', $restaurant->id)->where('revision', 3)->sole();
        $this->assertSame($original->id, $publication->restored_from_id);
        $this->assertTrue($manager->is($publication->publisher));
        $this->assertDatabaseHas('restaurant_audit_entries', [
            'restaurant_id' => $restaurant->id, 'actor_id' => $manager->id, 'action' => 'theme.rolled_back',
        ]);
    }

    public function test_current_membership_is_checked_in_the_mutation_and_restoration_is_tenant_scoped(): void
    {
        [$restaurant, $owner] = $this->restaurantAndEditor();
        [$other, $otherOwner] = $this->restaurantAndEditor(slug: 'another-restaurant');
        $studio = app(ManageRestaurantTheme::class);
        $studio->publish($other, $otherOwner, 0, ['preset' => 'modern']);
        $otherPublication = ThemePublication::sole();

        try {
            $studio->rollback($restaurant, $owner, 0, $otherPublication->id);
            $this->fail('Other restaurants’ theme publications must not be restored.');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame(ThemePublication::class, $exception->getModel());
        }

        $restaurant->users()->updateExistingPivot($owner->id, ['role' => RestaurantRole::Viewer->value]);
        try {
            $studio->saveDraft($restaurant, $owner, 0, ['preset' => 'coastal']);
            $this->fail('Revoked theme access must be checked during the mutation.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertSame(0, (int) $restaurant->refresh()->theme_revision);
        $this->assertNull($restaurant->theme_draft);
        $this->assertDatabaseCount('theme_publications', 1);
    }

    public function test_legacy_appearance_keeps_its_palette_and_layout_with_safe_defaults(): void
    {
        $legacy = MenuTheme::resolve([
            'version' => 1, 'preset' => 'luxury', 'accent' => '#123456', 'layout' => 'grid',
            'header_style' => 'cover', 'show_prices' => false,
        ]);

        $this->assertSame('#123456', $legacy['accent']);
        $this->assertSame('#1d1917', $legacy['background']);
        $this->assertSame('grid', $legacy['layout']);
        $this->assertSame('classic', $legacy['header_style']);
        $this->assertTrue($legacy['show_prices']);

        $unsafe = MenuTheme::resolve(['version' => 2, 'preset' => ['modern'], 'accent' => 'red;background:url(x)', 'radius' => 'unrecognized']);
        $this->assertSame('#9a3412', $unsafe['accent']);
        $this->assertSame('square', $unsafe['radius']);
        $this->assertSame('#ffffff', $unsafe['accent_ink']);
    }

    public function test_every_preset_is_valid_and_invalid_css_or_low_contrast_is_rejected(): void
    {
        foreach (array_keys(MenuTheme::PRESETS) as $preset) {
            $this->assertSame($preset, MenuTheme::validate(['preset' => $preset])['preset']);
        }

        foreach ([
            ['accent' => 'url(javascript:alert(1))'],
            ['navigation' => 'invalid'],
            ['show_images' => 'maybe'],
            ['text' => '#fffaf4'],
            ['muted' => '#ffffff'],
        ] as $invalid) {
            try {
                MenuTheme::validate($invalid + ['preset' => 'modern']);
                $this->fail('Invalid theme input must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey(array_key_first($invalid), $exception->errors());
            }
        }
    }

    /** @return array{Restaurant, User} */
    private function restaurantAndEditor(RestaurantRole $role = RestaurantRole::Owner, string $slug = 'restaurant'): array
    {
        $restaurant = Restaurant::create(['name' => 'Tableleaf', 'slug' => $slug]);
        $actor = User::factory()->create();
        $restaurant->users()->attach($actor, ['role' => $role->value]);

        return [$restaurant, $actor];
    }
}
