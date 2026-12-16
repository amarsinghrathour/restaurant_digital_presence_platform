<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RestaurantWhatsAppHandoffController extends Controller
{
    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->authorizedRestaurant($request, $slug);
        $handoffs = $restaurant->whatsAppHandoffs()
            ->with('order')
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('requested_at')
            ->paginate(30);

        return view('whatsapp.handoffs', compact('restaurant', 'handoffs'));
    }

    public function resolve(Request $request, string $slug, int $handoff): RedirectResponse
    {
        $restaurant = $this->authorizedRestaurant($request, $slug);
        $item = $restaurant->whatsAppHandoffs()->findOrFail($handoff);
        if ($item->status === 'open') {
            $item->forceFill(['status' => 'resolved', 'resolved_at' => now()])->save();
        }

        return redirect()->route('whatsapp.handoffs.index', $restaurant->slug)
            ->with('status', 'Waiter request marked as handled.');
    }

    private function authorizedRestaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        $role = $request->user()->restaurantRole($restaurant);
        abort_unless(in_array($role, [RestaurantRole::Owner, RestaurantRole::Manager, RestaurantRole::Waiter], true), 403);

        return $restaurant;
    }
}
