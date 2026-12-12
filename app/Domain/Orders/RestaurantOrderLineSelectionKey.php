<?php

namespace App\Domain\Orders;

class RestaurantOrderLineSelectionKey
{
    public function make(
        int $menuItemId,
        ?int $menuItemVariantId,
        string $itemName,
        ?string $variantName,
        string $categoryName,
        int $unitPriceMinor,
    ): string {
        return hash('sha256', json_encode([
            $menuItemId,
            $menuItemVariantId,
            $itemName,
            $variantName,
            $categoryName,
            $unitPriceMinor,
        ], JSON_THROW_ON_ERROR));
    }
}
