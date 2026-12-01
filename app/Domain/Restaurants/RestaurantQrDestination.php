<?php

namespace App\Domain\Restaurants;

enum RestaurantQrDestination: string
{
    case DefaultMenu = 'default_menu';
    case Menu = 'menu';
    case Category = 'category';
    case Table = 'table';

    public function label(): string
    {
        return match ($this) {
            self::DefaultMenu => 'Default menu',
            self::Menu => 'Specific menu',
            self::Category => 'Category',
            self::Table => 'Table',
        };
    }
}
