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
}
