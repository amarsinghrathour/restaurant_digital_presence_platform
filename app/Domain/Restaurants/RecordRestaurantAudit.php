<?php

namespace App\Domain\Restaurants;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RecordRestaurantAudit
{
    /** @param array<string, int|string|bool|null> $details */
    public function __invoke(Restaurant $restaurant, ?User $actor, string $action, array $details = []): void
    {
        DB::table('restaurant_audit_entries')->insert([
            'restaurant_id' => $restaurant->getKey(),
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'details' => json_encode((object) $details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
