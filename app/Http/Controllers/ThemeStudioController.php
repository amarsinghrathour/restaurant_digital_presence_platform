<?php

namespace App\Http\Controllers;

use App\Domain\Themes\ManageRestaurantTheme;
use App\Domain\Themes\MenuTheme;
use App\Models\Restaurant;
use App\Models\ThemePublication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ThemeStudioController extends Controller
{
    private const PREVIEW_HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    private const OPTIONS = [
        'layout' => 'Menu layout',
        'typography_heading' => 'Heading font',
        'typography_body' => 'Body font',
        'header_style' => 'Header',
        'radius' => 'Corner style',
        'navigation' => 'Category navigation',
        'category_style' => 'Category cards',
        'dish_style' => 'Dish cards',
        'story_style' => 'Story layout',
        'brand_position' => 'Header brand position',
        'footer_style' => 'Footer layout',
    ];

    private const COLORS = [
        'accent' => 'Accent',
        'background' => 'Background',
        'text' => 'Text',
        'surface' => 'Card background',
        'muted' => 'Secondary text',
    ];

    private const VISIBILITY = [
        'show_logo' => 'Logo',
        'show_images' => 'Images',
        'show_prices' => 'Prices',
        'show_descriptions' => 'Dish descriptions',
        'show_labels' => 'Dietary labels',
    ];

    private const HOME_SECTIONS = [
        'hero' => ['label' => 'Restaurant introduction', 'hint' => 'Brand, welcome message, photo and first actions.'],
        'browse_categories' => ['label' => 'Browse menu categories', 'hint' => 'Show guests a visual path into the menu.'],
        'kitchen_craft' => ['label' => 'Kitchen craft', 'hint' => 'Share how your restaurant cooks and welcomes guests.'],
        'featured_dishes' => ['label' => 'Featured dishes', 'hint' => 'Highlight available dishes marked as featured.'],
        'story' => ['label' => 'Our story', 'hint' => 'Use the published About page content.'],
        'gallery' => ['label' => 'Photo gallery', 'hint' => 'Show published restaurant gallery photos.'],
        'visit' => ['label' => 'Visit us', 'hint' => 'Location, opening hours and contact actions.'],
    ];

    public function __construct(private readonly ManageRestaurantTheme $themes) {}

    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->restaurant($request, $slug);
        $configuration = $restaurant->theme_draft ?? $restaurant->theme_published ?? [];
        $resolvedConfiguration = MenuTheme::resolve($configuration);
        $paletteDefaults = [];
        foreach (array_keys(MenuTheme::PRESETS) as $preset) {
            $paletteDefaults[$preset] = array_intersect_key(MenuTheme::resolve([
                'version' => 2, 'preset' => $preset,
            ]), self::COLORS);
        }

        $rules = MenuTheme::rules();
        $fieldValues = array_intersect_key($configuration, $rules);
        $fieldValues['preset'] = $resolvedConfiguration['preset'];
        $fieldValues['home_sections'] = $resolvedConfiguration['home_sections'];
        $fieldValues['description'] = array_key_exists('description', $configuration)
            ? $configuration['description']
            : $restaurant->description;
        foreach (array_keys($rules) as $field) {
            if (in_array($field, ['home_sections', 'home_sections.*', 'home_sections_present'], true)) {
                continue;
            }

            $old = $request->old($field, $fieldValues[$field] ?? null);
            $fieldValues[$field] = match (true) {
                is_bool($old) => $old ? '1' : '0',
                is_scalar($old) => (string) $old,
                default => '',
            };
        }
        $oldSections = $request->old('home_sections', $fieldValues['home_sections']);
        if ($request->old('home_sections_present')) {
            $oldSections = $request->old('home_sections', []);
        }
        $fieldValues['home_sections'] = is_array($oldSections) ? $oldSections : MenuTheme::HOME_SECTIONS;
        $sectionOrder = array_values(array_unique(array_merge(
            array_intersect($fieldValues['home_sections'], array_keys(self::HOME_SECTIONS)),
            array_diff(array_keys(self::HOME_SECTIONS), $fieldValues['home_sections']),
        )));
        $homeSections = [];
        foreach ($sectionOrder as $sectionId) {
            $homeSections[$sectionId] = self::HOME_SECTIONS[$sectionId];
        }
        if (! array_key_exists($fieldValues['preset'], MenuTheme::PRESETS)) {
            $fieldValues['preset'] = 'limestone';
        }

        $history = ThemePublication::where('restaurant_id', $restaurant->id)->with('publisher')
            ->orderByDesc('revision')->paginate(10, pageName: 'history');
        $publishedRevision = ThemePublication::where('restaurant_id', $restaurant->id)->max('revision');

        return view('theme-studio.index', [
            'restaurant' => $restaurant,
            'fieldValues' => $fieldValues,
            'presets' => MenuTheme::PRESETS,
            'settings' => self::OPTIONS,
            'choices' => MenuTheme::OPTIONS,
            'colors' => self::COLORS,
            'visibility' => self::VISIBILITY,
            'homeSections' => $homeSections,
            'paletteDefaults' => $paletteDefaults,
            'history' => $history,
            'publishedRevision' => (int) $publishedRevision,
        ]);
    }

    public function save(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $update = $request->validate([
            'revision' => 'required|integer|min:0',
            'intent' => 'required|in:draft,publish',
        ]);

        if ($update['intent'] === 'publish') {
            $this->themes->publish($restaurant, $request->user(), (int) $update['revision'], $request->all());

            return $this->back($restaurant, 'Theme published.');
        }

        $this->themes->saveDraft($restaurant, $request->user(), (int) $update['revision'], $request->all());

        return $this->back($restaurant, 'Draft saved.');
    }

    public function preview(Request $request, string $slug, PublicRestaurantSiteController $site): Response
    {
        $restaurant = $this->restaurant($request, $slug);
        try {
            $configuration = MenuTheme::validate($request->all());
        } catch (ValidationException $exception) {
            return response()->view('theme-studio.preview-errors', [
                'validationErrors' => $exception->validator->errors()->all(),
            ], 422, self::PREVIEW_HEADERS);
        }

        return response($site->renderPreview($request, $restaurant, $configuration), 200, self::PREVIEW_HEADERS);
    }

    public function rollback(Request $request, string $slug, int $publication): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $update = $request->validate(['revision' => 'required|integer|min:0']);
        $this->themes->rollback($restaurant, $request->user(), (int) $update['revision'], $publication);

        return $this->back($restaurant, 'Theme restored and published.');
    }

    private function restaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canEditAppearance(), 403);

        return $restaurant;
    }

    private function back(Restaurant $restaurant, string $status): RedirectResponse
    {
        return redirect()->route('theme-studio.index', $restaurant->slug)->with('status', $status);
    }
}
