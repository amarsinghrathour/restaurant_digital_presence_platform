<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\RestaurantPlanChange;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlatformPlanChangeController extends Controller
{
    public function index(Request $request): View
    {
        $this->requirePlatformAdmin();
        $status = $request->query('status');
        $validStatus = is_string($status) && in_array($status, ['pending', 'scheduled', 'approved', 'rejected', 'applied', 'cancelled'], true)
            ? $status
            : null;
        $changes = RestaurantPlanChange::query()
            ->with(['restaurant', 'targetPlan', 'requestedBy', 'reviewedBy'])
            ->when($validStatus !== null, fn ($query) => $query->where('status', $validStatus))
            ->latest('requested_at')
            ->paginate(25)
            ->withQueryString();

        return view('plans.platform-requests', compact('changes', 'validStatus'));
    }

    public function approve(Request $request, int $changeId, RecordRestaurantAudit $recordAudit): RedirectResponse
    {
        $admin = $this->requirePlatformAdmin();

        DB::transaction(function () use ($changeId, $admin, $recordAudit): void {
            $change = RestaurantPlanChange::query()->lockForUpdate()->findOrFail($changeId);
            if ($change->status !== 'pending') {
                throw ValidationException::withMessages(['change' => 'This plan request has already been reviewed.']);
            }

            $restaurant = Restaurant::query()->lockForUpdate()->findOrFail($change->restaurant_id);
            if ($change->source_plan_id !== $restaurant->restaurant_plan_id) {
                throw ValidationException::withMessages(['change' => 'The restaurant plan changed after this request was submitted. Ask for a fresh request.']);
            }
            $targetPlan = RestaurantPlan::query()->where('active', true)->lockForUpdate()->find($change->target_plan_id);
            if ($targetPlan === null) {
                throw ValidationException::withMessages(['change' => 'This plan is no longer available. Edit the request or ask the restaurant to submit another one.']);
            }

            $targetSnapshot = $targetPlan->assignmentSnapshot();
            if ($change->change_type === 'upgrade') {
                if ($restaurant->plan_expires_at !== null && ! $restaurant->plan_expires_at->isFuture()) {
                    throw ValidationException::withMessages(['change' => 'The current plan has expired. Reassign or renew a plan before approving an upgrade.']);
                }
                if (! $targetPlan->isHigherCapacityThan($restaurant->planSnapshot())) {
                    throw ValidationException::withMessages(['change' => 'The selected plan no longer offers higher capacity. Ask the restaurant to submit a new request.']);
                }

                $restaurant->plan()->associate($targetPlan);
                $restaurant->restaurant_plan_snapshot = $targetSnapshot;
                $restaurant->plan_expires_at = now()->addDays($targetPlan->duration_days);
                $restaurant->save();
                $change->target_plan_snapshot = $targetSnapshot;
                $change->status = 'approved';
                $change->effective_at = now();
                $recordAudit($restaurant, $admin, 'restaurant.plan_upgrade_approved', [
                    'request_id' => $change->id,
                    'plan_id' => $targetPlan->id,
                    'plan_name' => $targetPlan->name,
                    'expires_at' => $restaurant->plan_expires_at->toISOString(),
                ]);
            } elseif ($change->change_type === 'downgrade') {
                if ($restaurant->plan_expires_at === null || ! $restaurant->plan_expires_at->isFuture()) {
                    throw ValidationException::withMessages(['change' => 'The current plan must have a future expiry before a downgrade can be scheduled.']);
                }
                if (! $targetPlan->isLowerCapacityThan($restaurant->planSnapshot())) {
                    throw ValidationException::withMessages(['change' => 'The selected plan no longer offers lower capacity. Ask the restaurant to submit a new request.']);
                }

                $change->target_plan_snapshot = $targetSnapshot;
                $change->source_plan_id = $restaurant->restaurant_plan_id;
                $change->status = 'scheduled';
                $change->effective_at = $restaurant->plan_expires_at;
                $recordAudit($restaurant, $admin, 'restaurant.plan_downgrade_scheduled', [
                    'request_id' => $change->id,
                    'plan_id' => $targetPlan->id,
                    'plan_name' => $targetPlan->name,
                    'effective_at' => $change->effective_at->toISOString(),
                ]);
            } else {
                throw ValidationException::withMessages(['change' => 'This plan change type cannot be approved.']);
            }

            $change->reviewed_by = $admin->id;
            $change->reviewed_at = now();
            $change->save();
        });

        return redirect()->route('platform.admin.plan-changes.index')->with('status', 'Plan request approved.');
    }

    public function reject(Request $request, int $changeId): RedirectResponse
    {
        $admin = $this->requirePlatformAdmin();
        $request->merge(['reason' => is_string($request->input('reason')) ? trim($request->input('reason')) : $request->input('reason')]);
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        DB::transaction(function () use ($changeId, $admin, $data): void {
            $change = RestaurantPlanChange::query()->lockForUpdate()->findOrFail($changeId);
            if ($change->status !== 'pending') {
                throw ValidationException::withMessages(['change' => 'This plan request has already been reviewed.']);
            }

            $change->status = 'rejected';
            $change->rejection_reason = $data['reason'];
            $change->reviewed_by = $admin->id;
            $change->reviewed_at = now();
            $change->save();
        });

        return redirect()->route('platform.admin.plan-changes.index')->with('status', 'Plan request rejected with a reason.');
    }

    private function requirePlatformAdmin(): User
    {
        $user = auth('platform')->user();
        abort_unless($user instanceof User && $user->is_platform_admin, 403);

        if (config('platform.mfa_required') && blank($user->getAppAuthenticationSecret())) {
            throw new HttpResponseException(redirect('/platform/multi-factor-authentication/set-up'));
        }

        return $user;
    }
}
