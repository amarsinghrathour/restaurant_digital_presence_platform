<?php

namespace App\Http\Controllers;

use App\Domain\Plans\RestaurantPlanFeatures;
use App\Models\Restaurant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RestaurantServiceFeatureController extends Controller
{
    public function edit(Request $request, string $slug): View
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        $planSnapshot = $restaurant->planSnapshot();

        return view('service-features.index', [
            'restaurant' => $restaurant,
            'featureDefinitions' => RestaurantPlanFeatures::definitions(),
            'grantedFeatures' => $planSnapshot['features'],
            'preferences' => RestaurantPlanFeatures::normalize($restaurant->feature_preferences),
            'planSnapshot' => $planSnapshot,
            'planActive' => $restaurant->plan_expires_at === null || $restaurant->plan_expires_at->isFuture(),
        ]);
    }

    public function update(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        $data = $request->validate([
            'features' => ['sometimes', 'array:table_management,guest_ordering,kitchen_display,customer_order_tracking,order_receipts'],
            'features.table_management' => ['sometimes', 'boolean'],
            'features.guest_ordering' => ['sometimes', 'boolean'],
            'features.kitchen_display' => ['sometimes', 'boolean'],
            'features.customer_order_tracking' => ['sometimes', 'boolean'],
            'features.order_receipts' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $restaurant, $data): void {
            $current = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
            abort_unless($request->user()->restaurantRole($current)?->canManageStaff(), 403);

            $grantedFeatures = $current->planSnapshot()['features'];
            $submittedFeatures = RestaurantPlanFeatures::normalize($data['features'] ?? []);
            foreach ($submittedFeatures as $feature => $enabled) {
                if ($enabled && ! $grantedFeatures[$feature]) {
                    throw ValidationException::withMessages([
                        'features.'.$feature => 'This feature is not included in your assigned plan.',
                    ]);
                }
            }

            $preferences = RestaurantPlanFeatures::normalize($current->feature_preferences);
            foreach ($grantedFeatures as $feature => $isGranted) {
                if ($isGranted) {
                    $preferences[$feature] = $submittedFeatures[$feature];
                }
            }

            $effectiveFeatures = [];
            foreach ($grantedFeatures as $feature => $isGranted) {
                $effectiveFeatures[$feature] = $isGranted && $preferences[$feature];
            }
            RestaurantPlanFeatures::fromInput($effectiveFeatures);

            $current->feature_preferences = $preferences;
            $current->save();
        });

        return redirect()->route('workspace.features.edit', $restaurant->slug)
            ->with('status', 'Restaurant service preferences saved.');
    }

    private function manageableRestaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canManageStaff(), 403);

        return $restaurant;
    }
}
