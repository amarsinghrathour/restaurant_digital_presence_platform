<?php

namespace App\Models;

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
        'max_staff', 'max_qr_codes', 'max_custom_domains', 'active',
    ];

    protected $attributes = ['position' => 0, 'active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'max_menus' => 'integer',
            'max_dishes' => 'integer',
            'max_staff' => 'integer',
            'max_qr_codes' => 'integer',
            'max_custom_domains' => 'integer',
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

    /** @return array{version: int, plan_id: int, name: string, slug: string, description: ?string, max_menus: ?int, max_dishes: ?int, max_staff: ?int, max_qr_codes: ?int, max_custom_domains: ?int, assigned_at: string} */
    public function assignmentSnapshot(): array
    {
        return [
            'version' => 1,
            'plan_id' => (int) $this->getKey(),
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'max_menus' => $this->max_menus,
            'max_dishes' => $this->max_dishes,
            'max_staff' => $this->max_staff,
            'max_qr_codes' => $this->max_qr_codes,
            'max_custom_domains' => $this->max_custom_domains,
            'assigned_at' => now()->toISOString(),
        ];
    }
}
