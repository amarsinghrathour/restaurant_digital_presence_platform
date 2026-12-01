<?php

namespace App\Domain\Plans;

use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use Illuminate\Validation\ValidationException;

class EnforceRestaurantPlanLimit
{
    private const RESOURCE_LABELS = [
        'menus' => 'menu',
        'dishes' => 'dish',
        'staff' => 'staff member or invitation',
        'qr_codes' => 'active QR code',
        'custom_domains' => 'custom domain',
    ];

    public function __construct(private readonly RestaurantPlanUsage $usage) {}

    public function ensureAvailable(Restaurant $restaurant, string $resource, int $additional = 1): void
    {
        if ($additional < 1) {
            return;
        }

        $label = self::RESOURCE_LABELS[$resource] ?? throw new \InvalidArgumentException('Unsupported plan resource.');
        $plan = RestaurantPlan::query()->sharedLock()->findOrFail($restaurant->restaurant_plan_id);
        $limit = $plan->limitFor($resource);
        if ($limit === null) {
            return;
        }

        $current = $this->usage->forRestaurant($restaurant)[$resource];
        if ($current + $additional <= $limit) {
            return;
        }

        throw ValidationException::withMessages([
            'plan_limit' => sprintf(
                'The %s limit for your %s plan is %d. Upgrade your plan or remove existing %s before adding more.',
                $label,
                $plan->name,
                $limit,
                $label,
            ),
        ]);
    }
}
