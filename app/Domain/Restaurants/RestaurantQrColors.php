<?php

namespace App\Domain\Restaurants;

class RestaurantQrColors
{
    public static function areReadable(string $foreground, string $background): bool
    {
        if (! preg_match('/\A#[0-9a-f]{6}\z/i', $foreground) || ! preg_match('/\A#[0-9a-f]{6}\z/i', $background)) {
            return false;
        }

        return (self::luminance($background) + 0.05) / (self::luminance($foreground) + 0.05) >= 4.5;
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
