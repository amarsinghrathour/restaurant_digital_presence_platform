<?php

namespace App\Domain\Themes;

class MenuTheme
{
    public const PRESETS = [
        'modern' => ['label' => 'Modern Minimal', 'accent' => '#9a3412', 'background' => '#fffaf4', 'text' => '#292524'],
        'luxury' => ['label' => 'Luxury', 'accent' => '#e9bf76', 'background' => '#1d1917', 'text' => '#fff7e8'],
        'garden' => ['label' => 'Garden', 'accent' => '#275f43', 'background' => '#f3f8ef', 'text' => '#1f3329'],
        'coastal' => ['label' => 'Coastal', 'accent' => '#155e75', 'background' => '#eef9fb', 'text' => '#16353e'],
        'bistro' => ['label' => 'Bistro', 'accent' => '#932744', 'background' => '#fff2f4', 'text' => '#462836'],
        'street' => ['label' => 'Street Food', 'accent' => '#764203', 'background' => '#fff4cc', 'text' => '#30240d'],
    ];

    public static function resolve(?array $configuration): array
    {
        $preset = self::PRESETS[$configuration['preset'] ?? 'modern'] ?? self::PRESETS['modern'];

        return array_replace($preset, array_filter([
            'accent' => $configuration['accent'] ?? null,
            'layout' => $configuration['layout'] ?? 'grid',
        ]));
    }
}
