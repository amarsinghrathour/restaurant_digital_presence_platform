<?php

namespace App\Domain\Plans;

use App\Models\Restaurant;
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

        if ($restaurant->plan_expires_at !== null && ! $restaurant->plan_expires_at->isFuture()) {
            throw ValidationException::withMessages([
                'plan_expired' => 'Your assigned plan has expired. Ask your restaurant administrator to contact the Tableleaf team to renew or assign a plan.',
            ]);
        }

        $label = self::RESOURCE_LABELS[$resource] ?? throw new \InvalidArgumentException('Unsupported plan resource.');
        $plan = $restaurant->planSnapshot();
        $column = match ($resource) {
            'menus' => 'max_menus',
            'dishes' => 'max_dishes',
            'staff' => 'max_staff',
            'qr_codes' => 'max_qr_codes',
            'custom_domains' => 'max_custom_domains',
            default => throw new \InvalidArgumentException('Unsupported plan resource.'),
        };
        $limit = $plan[$column];
        if ($limit === null) {
            return;
        }

        $current = $this->usage->forRestaurant($restaurant)[$resource];
        if ($current + $additional <= $limit) {
            return;
        }

        throw ValidationException::withMessages([
            'plan_limit' => sprintf(
                'The %s limit for your assigned %s plan is %d. Ask your Tableleaf platform administrator to reassign your plan or remove existing %s before adding more.',
                $label,
                $plan['name'],
                $limit,
                $label,
            ),
        ]);
    }
}
