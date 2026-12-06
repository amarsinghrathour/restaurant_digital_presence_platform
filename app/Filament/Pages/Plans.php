<?php

namespace App\Filament\Pages;

use App\Domain\Plans\RestaurantPlanUsage;
use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\User;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Plans extends Page
{
    protected static ?string $slug = 'plans';

    protected static ?string $title = 'Plans and limits';

    protected static ?string $navigationLabel = 'Plans and limits';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.plans';

    public ?int $editingPlanId = null;

    public string $planName = '';

    public string $planSlug = '';

    public string $planDescription = '';

    public string $planPosition = '0';

    public string $maxMenus = '3';

    public string $maxDishes = '';

    public string $maxStaff = '';

    public string $maxQrCodes = '';

    public string $maxCustomDomains = '0';

    public bool $planActive = true;

    public ?string $selectedRestaurantId = null;

    public ?string $assignedPlanId = null;

    public string $restaurantSearch = '';

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'plans';
    }

    public function editPlan(int $planId): void
    {
        $this->requirePlatformAdmin();
        $plan = RestaurantPlan::query()->findOrFail($planId);

        $this->editingPlanId = $plan->id;
        $this->planName = $plan->name;
        $this->planSlug = $plan->slug;
        $this->planDescription = $plan->description ?? '';
        $this->planPosition = (string) $plan->position;
        $this->maxMenus = (string) ($plan->max_menus ?? '');
        $this->maxDishes = (string) ($plan->max_dishes ?? '');
        $this->maxStaff = (string) ($plan->max_staff ?? '');
        $this->maxQrCodes = (string) ($plan->max_qr_codes ?? '');
        $this->maxCustomDomains = (string) ($plan->max_custom_domains ?? '');
        $this->planActive = $plan->active;
    }

    public function savePlan(): void
    {
        $this->requirePlatformAdmin();
        $data = $this->validatedPlanData();

        if ($this->editingPlanId === null) {
            RestaurantPlan::create($data);
            session()->flash('status', 'Plan created.');
        } else {
            RestaurantPlan::query()->findOrFail($this->editingPlanId)->update($data);
            session()->flash('status', 'Plan updated. Existing restaurant data is preserved.');
        }

        $this->resetPlanForm();
    }

    public function cancelPlanEdit(): void
    {
        $this->requirePlatformAdmin();
        $this->resetPlanForm();
    }

    public function assignPlan(RecordRestaurantAudit $recordAudit): void
    {
        $admin = $this->requirePlatformAdmin();
        $data = $this->validate([
            'selectedRestaurantId' => ['required', 'integer', 'min:1', Rule::exists('restaurants', 'id')],
            'assignedPlanId' => ['required', 'integer', 'min:1', Rule::exists('restaurant_plans', 'id')->where('active', true)],
        ]);

        DB::transaction(function () use ($data, $admin, $recordAudit): void {
            $restaurant = Restaurant::query()->lockForUpdate()->findOrFail($data['selectedRestaurantId']);
            $plan = RestaurantPlan::query()->where('active', true)->lockForUpdate()->findOrFail($data['assignedPlanId']);
            $previousPlanId = $restaurant->restaurant_plan_id;
            if ((int) $previousPlanId === (int) $plan->id) {
                return;
            }

            $restaurant->plan()->associate($plan);
            $restaurant->save();
            $recordAudit($restaurant, $admin, 'restaurant.plan_assigned', [
                'previous_plan_id' => $previousPlanId,
                'plan_id' => $plan->id,
            ]);
        });

        $this->assignedPlanId = $data['assignedPlanId'];
        session()->flash('status', 'Restaurant plan assigned. Existing records were preserved. New records follow the selected plan limits.');
    }

    protected function getViewData(): array
    {
        $this->requirePlatformAdmin();
        $selectedRestaurant = $this->selectedRestaurantId === null
            ? null
            : Restaurant::query()->with('plan')->find($this->selectedRestaurantId);
        $selectedUsage = $selectedRestaurant === null
            ? null
            : app(RestaurantPlanUsage::class)->forRestaurant($selectedRestaurant);

        return [
            'plans' => RestaurantPlan::query()->orderBy('position')->orderBy('id')->get(),
            'restaurants' => Restaurant::query()
                ->when(trim($this->restaurantSearch) !== '', fn ($query) => $query->where(function ($query): void {
                    $search = '%'.trim($this->restaurantSearch).'%';
                    $query->where('name', 'like', $search)->orWhere('slug', 'like', $search);
                }))
                ->orderBy('name')->orderBy('id')->limit(50)->get(['id', 'name', 'slug', 'restaurant_plan_id']),
            'assignablePlans' => RestaurantPlan::query()->where('active', true)->orderBy('position')->orderBy('id')->get(),
            'selectedRestaurant' => $selectedRestaurant,
            'selectedUsage' => $selectedUsage,
            'capacityKeys' => [
                'menus' => 'max_menus',
                'dishes' => 'max_dishes',
                'staff' => 'max_staff',
                'qr_codes' => 'max_qr_codes',
                'custom_domains' => 'max_custom_domains',
            ],
        ];
    }

    private function validatedPlanData(): array
    {
        $this->planSlug = Str::slug($this->planSlug ?: $this->planName);
        $data = $this->validate([
            'planName' => ['required', 'string', 'max:100'],
            'planSlug' => ['required', 'string', 'max:80', 'alpha_dash', Rule::unique('restaurant_plans', 'slug')->ignore($this->editingPlanId)],
            'planDescription' => ['nullable', 'string', 'max:1000'],
            'planPosition' => ['required', 'integer', 'min:0', 'max:65535'],
            'maxMenus' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'maxDishes' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'maxStaff' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'maxQrCodes' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'maxCustomDomains' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'planActive' => ['required', 'boolean'],
        ]);

        $editingStarterPlan = $this->editingPlanId === null
            ? null
            : RestaurantPlan::query()->findOrFail($this->editingPlanId);
        if ($editingStarterPlan?->slug === 'starter') {
            $errors = [];
            if ($data['planSlug'] !== 'starter') {
                $errors['planSlug'] = 'The Starter plan slug is reserved and cannot be changed.';
            }
            if (! $data['planActive']) {
                $errors['planActive'] = 'The Starter plan must remain active for new restaurants.';
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        return [
            'name' => $data['planName'],
            'slug' => $data['planSlug'],
            'description' => $data['planDescription'] ?? null,
            'position' => $data['planPosition'],
            'max_menus' => $this->nullableCapacity($data['maxMenus'] ?? null),
            'max_dishes' => $this->nullableCapacity($data['maxDishes'] ?? null),
            'max_staff' => $this->nullableCapacity($data['maxStaff'] ?? null),
            'max_qr_codes' => $this->nullableCapacity($data['maxQrCodes'] ?? null),
            'max_custom_domains' => $this->nullableCapacity($data['maxCustomDomains'] ?? null),
            'active' => $data['planActive'],
        ];
    }

    private function nullableCapacity(?string $capacity): ?int
    {
        return $capacity === null || trim($capacity) === '' ? null : (int) $capacity;
    }

    private function resetPlanForm(): void
    {
        $this->reset('editingPlanId', 'planName', 'planSlug', 'planDescription');
        $this->planPosition = '0';
        $this->maxMenus = '3';
        $this->maxDishes = '';
        $this->maxStaff = '';
        $this->maxQrCodes = '';
        $this->maxCustomDomains = '0';
        $this->planActive = true;
    }

    private function requirePlatformAdmin(): User
    {
        $user = auth('platform')->user();
        abort_unless(
            $user instanceof User
                && $user->is_platform_admin
                && (! config('platform.mfa_required') || filled($user->getAppAuthenticationSecret())),
            403,
        );

        return $user;
    }
}
