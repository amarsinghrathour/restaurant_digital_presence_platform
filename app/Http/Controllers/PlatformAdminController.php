<?php

namespace App\Http\Controllers;

use App\Domain\Plans\RestaurantPlanFeatures;
use App\Domain\Plans\RestaurantPlanUsage;
use App\Domain\Restaurants\OnboardRestaurant;
use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\RestaurantPlanChange;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlatformAdminController extends Controller
{
    public function restaurants(): View
    {
        $this->requirePlatformAdmin();

        return view('platform.restaurants', [
            'restaurants' => Restaurant::with('users')->latest()->limit(100)->get(),
        ]);
    }

    public function onboardRestaurant(Request $request, OnboardRestaurant $onboard, RecordRestaurantAudit $recordAudit): RedirectResponse
    {
        $admin = $this->requirePlatformAdmin();
        $request->merge(['owner_email' => Str::lower(trim($request->string('owner_email')->toString()))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:100', 'alpha_dash:ascii', 'unique:restaurants,slug'],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:72'],
        ]);
        $data['slug'] = Str::slug($data['slug'] ?? $data['name']);
        validator(['slug' => $data['slug']], ['slug' => ['required', 'max:100', 'unique:restaurants,slug']])->validate();

        DB::transaction(function () use ($onboard, $recordAudit, $admin, $data): void {
            $restaurant = $onboard([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'owner_name' => $data['owner_name'],
                'owner_email' => $data['owner_email'],
                'password' => $data['password'],
            ]);
            $recordAudit($restaurant, $admin, 'restaurant.onboarded');
        });

        return redirect()->route('platform.admin.restaurants')->with('status', 'Restaurant and owner account created.');
    }

    public function plans(Request $request, RestaurantPlanUsage $planUsage): View
    {
        $this->requirePlatformAdmin();
        $selectedRestaurantId = $request->integer('restaurant_id') ?: null;
        $selectedRestaurant = $selectedRestaurantId === null
            ? null
            : Restaurant::query()->find($selectedRestaurantId);

        return view('platform.plans', [
            'plans' => RestaurantPlan::query()->orderBy('position')->orderBy('id')->get(),
            'restaurants' => Restaurant::query()
                ->when($request->filled('search'), function ($query) use ($request): void {
                    $search = '%'.trim($request->string('search')->toString()).'%';
                    $query->where(fn ($query) => $query->where('name', 'like', $search)->orWhere('slug', 'like', $search));
                })
                ->orderBy('name')->orderBy('id')->limit(50)->get(['id', 'name', 'slug', 'restaurant_plan_id', 'plan_expires_at']),
            'assignablePlans' => RestaurantPlan::query()->where('active', true)->orderBy('position')->orderBy('id')->get(),
            'selectedRestaurant' => $selectedRestaurant,
            'selectedPlanSnapshot' => $selectedRestaurant?->planSnapshot(),
            'selectedUsage' => $selectedRestaurant === null ? null : $planUsage->forRestaurant($selectedRestaurant),
            'capacityKeys' => [
                'menus' => 'max_menus',
                'dishes' => 'max_dishes',
                'staff' => 'max_staff',
                'qr_codes' => 'max_qr_codes',
                'custom_domains' => 'max_custom_domains',
            ],
            'featureDefinitions' => RestaurantPlanFeatures::definitions(),
            'editingPlan' => $request->filled('edit') ? RestaurantPlan::query()->findOrFail($request->integer('edit')) : null,
        ]);
    }

    public function savePlan(Request $request): RedirectResponse
    {
        $this->requirePlatformAdmin();
        $editingPlanId = $request->integer('plan_id') ?: null;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['nullable', 'string', 'max:80', 'alpha_dash'],
            'description' => ['nullable', 'string', 'max:1000'],
            'position' => ['required', 'integer', 'min:0', 'max:65535'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'max_menus' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'max_dishes' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'max_staff' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'max_qr_codes' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'max_custom_domains' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'features' => ['sometimes', 'array:table_management,guest_ordering,kitchen_display,customer_order_tracking,order_receipts,whatsapp_automation'],
            'features.table_management' => ['sometimes', 'boolean'],
            'features.guest_ordering' => ['sometimes', 'boolean'],
            'features.kitchen_display' => ['sometimes', 'boolean'],
            'features.customer_order_tracking' => ['sometimes', 'boolean'],
            'features.order_receipts' => ['sometimes', 'boolean'],
            'features.whatsapp_automation' => ['sometimes', 'boolean'],
            'active' => ['required', 'boolean'],
        ]);
        $features = RestaurantPlanFeatures::fromInput($data['features'] ?? []);
        $data['slug'] = Str::slug($data['slug'] ?: $data['name']);
        validator(['slug' => $data['slug']], [
            'slug' => ['required', 'max:80', Rule::unique('restaurant_plans', 'slug')->ignore($editingPlanId)],
        ])->validate();

        $editingPlan = $editingPlanId === null ? null : RestaurantPlan::query()->findOrFail($editingPlanId);
        if ($editingPlan?->slug === 'starter') {
            $errors = [];
            if ($data['slug'] !== 'starter') {
                $errors['slug'] = 'The Starter plan slug is reserved and cannot be changed.';
            }
            if (! $data['active']) {
                $errors['active'] = 'The Starter plan must remain active for new restaurants.';
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        $planData = [
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'] ?? null,
            'position' => $data['position'],
            'duration_days' => $data['duration_days'],
            'max_menus' => $this->nullableCapacity($data['max_menus'] ?? null),
            'max_dishes' => $this->nullableCapacity($data['max_dishes'] ?? null),
            'max_staff' => $this->nullableCapacity($data['max_staff'] ?? null),
            'max_qr_codes' => $this->nullableCapacity($data['max_qr_codes'] ?? null),
            'max_custom_domains' => $this->nullableCapacity($data['max_custom_domains'] ?? null),
            'features' => $features,
            'active' => $data['active'],
        ];

        if ($editingPlan === null) {
            RestaurantPlan::create($planData);
            $message = 'Plan created.';
        } else {
            $editingPlan->update($planData);
            $message = 'Plan updated. Existing restaurant data is preserved.';
        }

        return redirect()->route('platform.admin.plans')->with('status', $message);
    }

    public function assignPlan(Request $request, RecordRestaurantAudit $recordAudit): RedirectResponse
    {
        $admin = $this->requirePlatformAdmin();
        $data = $request->validate([
            'restaurant_id' => ['required', 'integer', 'min:1', Rule::exists('restaurants', 'id')],
            'plan_id' => ['required', 'integer', 'min:1', Rule::exists('restaurant_plans', 'id')->where('active', true)],
        ]);

        $assignment = DB::transaction(function () use ($data, $admin, $recordAudit): array {
            $restaurant = Restaurant::query()->lockForUpdate()->findOrFail($data['restaurant_id']);
            $plan = RestaurantPlan::query()->where('active', true)->lockForUpdate()->findOrFail($data['plan_id']);
            $previousPlanId = $restaurant->restaurant_plan_id;
            $previousSnapshot = $restaurant->planSnapshot();

            RestaurantPlanChange::query()
                ->where('restaurant_id', $restaurant->id)
                ->whereIn('status', ['pending', 'scheduled'])
                ->update([
                    'status' => 'cancelled',
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => 'Superseded by a direct platform plan assignment.',
                    'updated_at' => now(),
                ]);

            $restaurant->plan()->associate($plan);
            $restaurant->restaurant_plan_snapshot = $plan->assignmentSnapshot();
            $restaurant->plan_expires_at = now()->addDays($plan->duration_days);
            $restaurant->save();
            $recordAudit($restaurant, $admin, 'restaurant.plan_assigned', [
                'previous_plan_id' => $previousPlanId,
                'plan_id' => $plan->id,
                'previous_plan_name' => $previousSnapshot['name'],
                'plan_name' => $restaurant->restaurant_plan_snapshot['name'],
                'expires_at' => $restaurant->plan_expires_at?->toISOString(),
            ]);

            return [
                'duration_days' => $plan->duration_days,
                'expires_at' => $restaurant->plan_expires_at->format('M j, Y'),
            ];
        });

        return redirect()->route('platform.admin.plans', ['restaurant_id' => $data['restaurant_id']])
            ->with('status', 'Restaurant plan assigned for '.$assignment['duration_days'].' days. Existing records were preserved; the plan expires on '.$assignment['expires_at'].'.');
    }

    private function nullableCapacity(?string $capacity): ?int
    {
        return $capacity === null || trim($capacity) === '' ? null : (int) $capacity;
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
