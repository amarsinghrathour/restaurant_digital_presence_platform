<?php

namespace App\Domain\Themes;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MenuTheme
{
    public const PRESETS = [
        'modern' => [
            'label' => 'Modern Minimal',
            'accent' => '#9a3412', 'background' => '#fffaf4', 'text' => '#292524', 'surface' => '#ffffff', 'muted' => '#655751',
            'header_style' => 'minimal', 'typography_heading' => 'sans', 'radius' => 'square',
        ],
        'luxury' => [
            'label' => 'Luxury',
            'accent' => '#e9bf76', 'background' => '#1d1917', 'text' => '#fff7e8', 'surface' => '#2d2521', 'muted' => '#d4c2af',
            'header_style' => 'cover', 'typography_heading' => 'editorial', 'radius' => 'square', 'layout' => 'list',
        ],
        'garden' => [
            'label' => 'Garden',
            'accent' => '#275f43', 'background' => '#f3f8ef', 'text' => '#1f3329', 'surface' => '#ffffff', 'muted' => '#466052',
            'header_style' => 'cover', 'typography_body' => 'humanist', 'radius' => 'round',
        ],
        'coastal' => [
            'label' => 'Coastal',
            'accent' => '#155e75', 'background' => '#eef9fb', 'text' => '#16353e', 'surface' => '#ffffff', 'muted' => '#405e67',
            'header_style' => 'cover', 'typography_heading' => 'sans', 'radius' => 'round', 'navigation' => 'compact',
        ],
        'bistro' => [
            'label' => 'Bistro',
            'accent' => '#932744', 'background' => '#fff2f4', 'text' => '#462836', 'surface' => '#fffafa', 'muted' => '#6d4958',
            'header_style' => 'classic', 'typography_heading' => 'editorial', 'typography_body' => 'serif', 'layout' => 'list',
        ],
        'street' => [
            'label' => 'Street Food',
            'accent' => '#764203', 'background' => '#fff4cc', 'text' => '#30240d', 'surface' => '#fff9e5', 'muted' => '#5d4b25',
            'header_style' => 'classic', 'typography_heading' => 'sans', 'typography_body' => 'humanist', 'navigation' => 'compact',
        ],
        'limestone' => [
            'label' => 'Limestone & Indigo',
            'accent' => '#0b1a7d', 'background' => '#fbf9f4', 'text' => '#1b1c19', 'surface' => '#ffffff', 'muted' => '#454652',
            'header_style' => 'cover', 'typography_heading' => 'editorial', 'typography_body' => 'sans', 'radius' => 'soft',
        ],
    ];

    public const HOME_SECTIONS = ['hero', 'browse_categories', 'kitchen_craft', 'featured_dishes', 'story', 'gallery', 'visit'];

    public const OPTIONS = [
        'layout' => ['grid' => 'Grid', 'list' => 'List'],
        'typography_heading' => ['serif' => 'Classic serif', 'sans' => 'Modern sans', 'editorial' => 'Editorial serif'],
        'typography_body' => ['sans' => 'Modern sans', 'humanist' => 'Humanist sans', 'serif' => 'Classic serif'],
        'header_style' => ['classic' => 'Classic', 'minimal' => 'Minimal', 'cover' => 'Photo cover'],
        'radius' => ['square' => 'Square', 'soft' => 'Soft', 'round' => 'Rounded'],
        'navigation' => ['tabs' => 'Tabs', 'compact' => 'Compact', 'hidden' => 'Hidden'],
        'category_style' => ['fade' => 'Split photo', 'overlay' => 'Full photo overlay', 'compact' => 'Compact thumbnail'],
        'dish_style' => ['action' => 'Image card', 'row' => 'Compact row', 'minimal' => 'Editorial list'],
        'story_style' => ['banner' => 'Image banner', 'quote' => 'Editorial quote', 'feature' => 'Image and story'],
        'brand_position' => ['split' => 'Brand left', 'centered' => 'Centered brand'],
        'footer_style' => ['hospitality' => 'Hospitality details', 'compact' => 'Compact footer'],
    ];

    public const COLOR_FIELDS = ['accent', 'background', 'text', 'surface', 'muted'];

    public const TOGGLE_FIELDS = ['show_logo', 'show_images', 'show_prices', 'show_descriptions', 'show_labels'];

    private const DEFAULTS = [
        'layout' => 'grid',
        'typography_heading' => 'serif',
        'typography_body' => 'sans',
        'header_style' => 'classic',
        'radius' => 'soft',
        'navigation' => 'tabs',
        'category_style' => 'fade',
        'dish_style' => 'action',
        'story_style' => 'feature',
        'brand_position' => 'split',
        'footer_style' => 'hospitality',
        'show_logo' => true,
        'show_images' => true,
        'show_prices' => true,
        'show_descriptions' => true,
        'show_labels' => true,
    ];

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $rules = [
            'preset' => ['required', 'string', Rule::in(array_keys(self::PRESETS))],
            'description' => ['nullable', 'string', 'max:1000'],
            'home_sections' => ['sometimes', 'array', 'min:1', 'max:'.count(self::HOME_SECTIONS)],
            'home_sections.*' => ['string', 'distinct', Rule::in(self::HOME_SECTIONS)],
            'home_sections_present' => ['nullable', 'boolean'],
        ];

        foreach (self::COLOR_FIELDS as $field) {
            $rules[$field] = ['nullable', 'string', 'regex:/\A#[0-9a-f]{6}\z/i'];
        }

        foreach (self::OPTIONS as $field => $options) {
            $rules[$field] = ['nullable', 'string', Rule::in(array_keys($options))];
        }

        foreach (self::TOGGLE_FIELDS as $field) {
            $rules[$field] = ['nullable', 'boolean'];
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    public static function validate(array $input): array
    {
        $validated = Validator::make($input, self::rules())->validate();
        $configuration = self::normalize($validated);
        if (array_key_exists('home_sections_present', $validated) && $configuration['home_sections'] === []) {
            throw ValidationException::withMessages([
                'home_sections' => 'Keep at least one home page section visible.',
            ]);
        }

        $theme = self::resolve($configuration);
        $errors = [];
        foreach (['text', 'muted'] as $field) {
            if (min(self::contrast($theme[$field], $theme['background']), self::contrast($theme[$field], $theme['surface'])) < 4.5) {
                $label = $field === 'text' ? 'Text' : 'Muted text';
                $errors[$field] = "$label must contrast at least 4.5 to 1 against both the background and surface.";
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $configuration + ['description' => $validated['description'] ?? null];
    }

    /** @return array<string, mixed> */
    public static function normalize(array $input): array
    {
        $normalized = [
            'version' => 2,
            'preset' => is_string($input['preset'] ?? null) && isset(self::PRESETS[$input['preset']]) ? $input['preset'] : 'modern',
        ];

        foreach (self::COLOR_FIELDS as $field) {
            $value = $input[$field] ?? null;
            if (is_string($value) && preg_match('/\A#[0-9a-f]{6}\z/i', $value)) {
                $normalized[$field] = strtolower($value);
            }
        }

        foreach (self::OPTIONS as $field => $options) {
            $value = $input[$field] ?? null;
            if (is_string($value) && isset($options[$value])) {
                $normalized[$field] = $value;
            }
        }

        foreach (self::TOGGLE_FIELDS as $field) {
            $value = $input[$field] ?? null;
            if (in_array($value, [true, false, 0, 1, '0', '1'], true)) {
                $normalized[$field] = (bool) $value;
            }
        }

        $homeSections = array_key_exists('home_sections_present', $input)
            ? ($input['home_sections'] ?? [])
            : ($input['home_sections'] ?? self::HOME_SECTIONS);
        if (is_array($homeSections)) {
            $normalized['home_sections'] = array_values(array_unique(array_filter(
                $homeSections,
                static fn (mixed $section): bool => is_string($section) && in_array($section, self::HOME_SECTIONS, true),
            )));
        }

        return $normalized;
    }

    /** @return array<string, mixed> */
    public static function resolve(?array $configuration): array
    {
        $configuration ??= [];
        $normalized = self::normalize($configuration);
        if (! array_key_exists('preset', $configuration)) {
            $normalized['preset'] = 'limestone';
        }
        $preset = self::PRESETS[$normalized['preset']];

        if (($configuration['version'] ?? null) === 2) {
            $theme = array_replace(self::DEFAULTS, $preset, $normalized);
        } else {
            $legacyColors = array_intersect_key($preset, array_flip([...self::COLOR_FIELDS, 'label']));
            $legacyOverrides = array_intersect_key($normalized, array_flip(['preset', 'accent', 'layout']));
            $theme = array_replace(self::DEFAULTS, $legacyColors, $legacyOverrides, ['version' => 1]);
        }

        $theme['home_sections'] = $normalized['home_sections'];

        return $theme + [
            'accent_ink' => self::contrast($theme['accent'], '#000000') >= self::contrast($theme['accent'], '#ffffff')
                ? '#000000'
                : '#ffffff',
        ];
    }

    private static function contrast(string $firstColor, string $secondColor): float
    {
        $first = self::luminance($firstColor);
        $second = self::luminance($secondColor);

        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }

    private static function luminance(string $color): float
    {
        [$red, $green, $blue] = array_map(static function (string $component): float {
            $channel = hexdec($component) / 255;

            return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }
}
