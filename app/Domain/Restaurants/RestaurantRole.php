<?php

namespace App\Domain\Restaurants;

enum RestaurantRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case MenuEditor = 'menu_editor';
    case PricingManager = 'pricing_manager';
    case Kitchen = 'kitchen';
    case Viewer = 'viewer';

    public function canManageStaff(): bool
    {
        return $this === self::Owner || $this === self::Manager;
    }

    public function canEditMenu(): bool
    {
        return $this === self::Owner || $this === self::Manager || $this === self::MenuEditor;
    }

    public function canEditPrices(): bool
    {
        return $this === self::Owner || $this === self::Manager || $this === self::PricingManager;
    }

    public function canEditAppearance(): bool
    {
        return $this === self::Owner || $this === self::Manager;
    }

    public function canManageOrderStatuses(): bool
    {
        return $this === self::Owner || $this === self::Manager || $this === self::Kitchen;
    }
}
