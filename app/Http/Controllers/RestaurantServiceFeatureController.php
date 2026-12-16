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
            'upiSettingsAvailable' => $planSnapshot['features']['guest_ordering'],
        ]);
    }

    public function update(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        $data = $request->validate([
            'features' => ['sometimes', 'array:table_management,guest_ordering,kitchen_display,customer_order_tracking,order_receipts,whatsapp_automation'],
            'features.table_management' => ['sometimes', 'boolean'],
            'features.guest_ordering' => ['sometimes', 'boolean'],
            'features.kitchen_display' => ['sometimes', 'boolean'],
            'features.customer_order_tracking' => ['sometimes', 'boolean'],
            'features.order_receipts' => ['sometimes', 'boolean'],
            'features.whatsapp_automation' => ['sometimes', 'boolean'],
            'upi_vpa' => ['sometimes', 'nullable', 'string', 'max:255', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]{1,254}@[A-Za-z0-9][A-Za-z0-9.-]{1,63}\z/'],
            'upi_payment_validity_minutes' => ['sometimes', 'integer', 'between:1,120'],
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

            $hasUpiSettings = array_key_exists('upi_vpa', $data) || array_key_exists('upi_payment_validity_minutes', $data);
            if ($hasUpiSettings && (! $grantedFeatures['guest_ordering'] || ($current->plan_expires_at !== null && ! $current->plan_expires_at->isFuture()))) {
                throw ValidationException::withMessages([
                    'upi_vpa' => 'UPI checkout requires guest ordering in an active plan.',
                ]);
            }
            if (array_key_exists('upi_vpa', $data) && filled($data['upi_vpa']) && $current->currency !== 'INR') {
                throw ValidationException::withMessages([
                    'upi_vpa' => 'UPI checkout is available only when your restaurant currency is INR.',
                ]);
            }

            if (array_key_exists('upi_vpa', $data)) {
                $current->upi_vpa = filled($data['upi_vpa']) ? trim($data['upi_vpa']) : null;
            }
            if (array_key_exists('upi_payment_validity_minutes', $data)) {
                $current->upi_payment_validity_minutes = (int) $data['upi_payment_validity_minutes'];
            }
            $current->feature_preferences = $preferences;
            $current->save();
        });

        return redirect()->route('workspace.features.edit', $restaurant->slug)
            ->with('status', 'Restaurant service and UPI checkout settings saved.');
    }

    private function manageableRestaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canManageStaff(), 403);

        return $restaurant;
    }
}
