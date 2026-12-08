<?php

namespace App\Models;

use App\Domain\Plans\RestaurantPlanFeatures;
use Database\Factories\RestaurantPlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestaurantPlan extends Model
{
    /** @use HasFactory<RestaurantPlanFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'description', 'position', 'max_menus', 'max_dishes',
        'max_staff', 'max_qr_codes', 'max_custom_domains', 'features', 'duration_days', 'active',
    ];

    protected $attributes = ['position' => 0, 'features' => '[]', 'active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'duration_days' => 'integer',
            'max_menus' => 'integer',
            'max_dishes' => 'integer',
            'max_staff' => 'integer',
            'max_qr_codes' => 'integer',
            'max_custom_domains' => 'integer',
            'features' => 'array',
            'active' => 'boolean',
        ];
    }

    public function restaurants(): HasMany
    {
        return $this->hasMany(Restaurant::class, 'restaurant_plan_id');
    }

    public function limitFor(string $resource): ?int
    {
        $column = match ($resource) {
            'menus' => 'max_menus',
            'dishes' => 'max_dishes',
            'staff' => 'max_staff',
            'qr_codes' => 'max_qr_codes',
            'custom_domains' => 'max_custom_domains',
            default => throw new \InvalidArgumentException('Unsupported plan resource.'),
        };

        return $this->getAttribute($column);
    }

    /** @param array<string, mixed> $otherPlanSnapshot */
    public function isHigherCapacityThan(array $otherPlanSnapshot): bool
    {
        return $this->dominates($otherPlanSnapshot);
    }

    /** @param array<string, mixed> $otherPlanSnapshot */
    public function isLowerCapacityThan(array $otherPlanSnapshot): bool
    {
        $limits = ['max_menus', 'max_dishes', 'max_staff', 'max_qr_codes', 'max_custom_domains'];
        $thisSnapshot = $this->assignmentSnapshot();
        $strictlyLower = false;

        foreach ($limits as $limit) {
            $thisValue = $thisSnapshot[$limit];
            $otherValue = $otherPlanSnapshot[$limit] ?? null;
            if ($thisValue === null && $otherValue !== null) {
                return false;
            }
            if ($thisValue !== null && $otherValue !== null && $thisValue > $otherValue) {
                return false;
            }
            if ($thisValue !== null && $otherValue === null) {
                $strictlyLower = true;
            } elseif ($thisValue !== null && $otherValue !== null && $thisValue < $otherValue) {
                $strictlyLower = true;
            }
        }

        $thisFeatures = RestaurantPlanFeatures::normalize($this->features);
        $otherFeatures = RestaurantPlanFeatures::normalize($otherPlanSnapshot['features'] ?? null);
        foreach ($thisFeatures as $feature => $enabled) {
            if ($enabled && ! $otherFeatures[$feature]) {
                return false;
            }
            if (! $enabled && $otherFeatures[$feature]) {
                $strictlyLower = true;
            }
        }

        return $strictlyLower;
    }

    /** @param array<string, mixed> $otherPlanSnapshot */
    private function dominates(array $otherPlanSnapshot): bool
    {
        $limits = ['max_menus', 'max_dishes', 'max_staff', 'max_qr_codes', 'max_custom_domains'];
        $thisSnapshot = $this->assignmentSnapshot();
        $strictlyHigher = false;

        foreach ($limits as $limit) {
            $thisValue = $thisSnapshot[$limit];
            $otherValue = $otherPlanSnapshot[$limit] ?? null;
            if ($otherValue === null && $thisValue !== null) {
                return false;
            }
            if ($otherValue !== null && $thisValue !== null && $thisValue < $otherValue) {
                return false;
            }
            if ($otherValue !== null && $thisValue === null) {
                $strictlyHigher = true;
            } elseif ($otherValue !== null && $thisValue !== null && $thisValue > $otherValue) {
                $strictlyHigher = true;
            }
        }

        $thisFeatures = RestaurantPlanFeatures::normalize($this->features);
        $otherFeatures = RestaurantPlanFeatures::normalize($otherPlanSnapshot['features'] ?? null);
        foreach ($thisFeatures as $feature => $enabled) {
            if ($otherFeatures[$feature] && ! $enabled) {
                return false;
            }
            if ($enabled && ! $otherFeatures[$feature]) {
                $strictlyHigher = true;
            }
        }

        return $strictlyHigher;
    }

    /** @return array{version: int, plan_id: int, name: string, slug: string, description: ?string, duration_days: int, max_menus: ?int, max_dishes: ?int, max_staff: ?int, max_qr_codes: ?int, max_custom_domains: ?int, features: array<string, bool>, assigned_at: string} */
    public function assignmentSnapshot(): array
    {
        return [
            'version' => 2,
            'plan_id' => (int) $this->getKey(),
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'duration_days' => $this->duration_days,
            'max_menus' => $this->max_menus,
            'max_dishes' => $this->max_dishes,
            'max_staff' => $this->max_staff,
            'max_qr_codes' => $this->max_qr_codes,
            'max_custom_domains' => $this->max_custom_domains,
            'features' => RestaurantPlanFeatures::normalize($this->features),
            'assigned_at' => now()->toISOString(),
        ];
    }
}
