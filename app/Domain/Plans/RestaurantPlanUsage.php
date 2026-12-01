<?php

namespace App\Domain\Plans;

use App\Models\Restaurant;
use Illuminate\Support\Facades\DB;

class RestaurantPlanUsage
{
    /**
     * @return array{menus: int, dishes: int, staff: int, qr_codes: int, custom_domains: int}
     */
    public function forRestaurant(Restaurant $restaurant): array
    {
        $staff = DB::table('restaurant_user')->where('restaurant_id', $restaurant->id)
            ->where('role', '!=', 'owner')->count();
        $pendingInvitations = DB::table('restaurant_invitations')->where('restaurant_id', $restaurant->id)
            ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count();

        return [
            'menus' => $restaurant->menus()->count(),
            'dishes' => $restaurant->items()->count(),
            'staff' => $staff + $pendingInvitations,
            'qr_codes' => DB::table('restaurant_qr_codes')->where('restaurant_id', $restaurant->id)->where('active', true)->count(),
            'custom_domains' => DB::table('restaurant_domains')->where('restaurant_id', $restaurant->id)->count(),
        ];
    }
}
