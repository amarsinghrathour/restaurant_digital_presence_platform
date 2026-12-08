<?php

namespace App\Http\Controllers;

use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\RestaurantPlanChange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RestaurantPlanController extends Controller
{
    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        $currentPlan = $restaurant->planSnapshot();
        $planIsActive = $restaurant->plan_expires_at === null || $restaurant->plan_expires_at->isFuture();
        $plans = RestaurantPlan::query()->where('active', true)->orderBy('position')->orderBy('id')->get()
            ->reject(fn (RestaurantPlan $plan): bool => $plan->id === $restaurant->restaurant_plan_id);
        $upgradePlans = $plans->filter(fn (RestaurantPlan $plan): bool => $plan->isHigherCapacityThan($currentPlan));
        $downgradePlans = $plans->filter(fn (RestaurantPlan $plan): bool => $plan->isLowerCapacityThan($currentPlan));
        $pendingChange = $restaurant->pendingPlanChange()->with('targetPlan')->first();
        $latestChange = $restaurant->planChanges()->with('targetPlan')->latest('requested_at')->first();

        return view('plans.restaurant-index', compact(
            'restaurant', 'currentPlan', 'planIsActive', 'upgradePlans', 'downgradePlans', 'pendingChange', 'latestChange',
        ));
    }

    public function request(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'min:1', Rule::exists('restaurant_plans', 'id')->where('active', true)],
            'change_type' => ['required', Rule::in(['upgrade', 'downgrade'])],
        ]);

        DB::transaction(function () use ($restaurant, $request, $data): void {
            $lockedRestaurant = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
            if ($lockedRestaurant->pendingPlanChange()->exists()) {
                throw ValidationException::withMessages(['plan_id' => 'A plan change request is already awaiting a decision or scheduled for expiry.']);
            }

            $currentPlan = $lockedRestaurant->planSnapshot();
            $isActive = $lockedRestaurant->plan_expires_at === null || $lockedRestaurant->plan_expires_at->isFuture();
            $targetPlan = RestaurantPlan::query()->where('active', true)->lockForUpdate()->findOrFail($data['plan_id']);

            if ($data['change_type'] === 'upgrade') {
                if (! $isActive) {
                    throw ValidationException::withMessages(['plan_id' => 'An upgrade can only be requested while your current plan is active.']);
                }
                if (! $targetPlan->isHigherCapacityThan($currentPlan)) {
                    throw ValidationException::withMessages(['plan_id' => 'Choose a plan with equal or higher capacity to request an upgrade.']);
                }
            } else {
                if ($lockedRestaurant->plan_expires_at === null) {
                    throw ValidationException::withMessages(['plan_id' => 'Ask the Tableleaf team to record your current plan expiry before requesting a downgrade.']);
                }
                if (! $lockedRestaurant->plan_expires_at->isFuture()) {
                    throw ValidationException::withMessages(['plan_id' => 'Your current plan has expired; contact the Tableleaf team to renew or assign a plan.']);
                }
                if (! $targetPlan->isLowerCapacityThan($currentPlan)) {
                    throw ValidationException::withMessages(['plan_id' => 'Choose a plan with lower capacity to request a downgrade.']);
                }
            }

            RestaurantPlanChange::query()->create([
                'restaurant_id' => $lockedRestaurant->id,
                'source_plan_id' => $lockedRestaurant->restaurant_plan_id,
                'target_plan_id' => $targetPlan->id,
                'change_type' => $data['change_type'],
                'status' => 'pending',
                'requested_by' => $request->user()->id,
                'requested_at' => now(),
            ]);
        });

        return redirect()->route('restaurant-plans.index', $restaurant->slug)
            ->with('status', 'Your plan change request has been sent to the Tableleaf team.');
    }

    private function manageableRestaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canManageStaff(), 403);

        return $restaurant;
    }
}
