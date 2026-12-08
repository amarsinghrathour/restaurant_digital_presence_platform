<?php

namespace App\Models;

use App\Domain\Restaurants\ManageRestaurantCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Restaurant extends Model
{
    protected $attributes = ['currency' => 'INR'];

    protected $fillable = ['name', 'slug', 'description', 'currency', 'theme_draft', 'theme_published', 'published_at'];

    protected function casts(): array
    {
        return [
            'theme_draft' => 'array',
            'theme_published' => 'array',
            'restaurant_plan_snapshot' => 'array',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Restaurant $restaurant): void {
            $restaurant->qr_key = (string) Str::ulid();
            if ($restaurant->restaurant_plan_id === null) {
                $restaurant->restaurant_plan_id = RestaurantPlan::query()
                    ->where('slug', 'starter')->where('active', true)->value('id');
                if ($restaurant->restaurant_plan_id === null) {
                    throw new \LogicException('An active Starter plan is required before creating restaurants.');
                }
            }

            $restaurant->restaurant_plan_snapshot = RestaurantPlan::query()
                ->findOrFail($restaurant->restaurant_plan_id)
                ->assignmentSnapshot();
        });
        static::updating(function (Restaurant $restaurant): void {
            if ($restaurant->isDirty('restaurant_plan_id')) {
                $restaurant->restaurant_plan_snapshot = RestaurantPlan::query()
                    ->findOrFail($restaurant->restaurant_plan_id)
                    ->assignmentSnapshot();
            }
        });
        static::created(fn (Restaurant $restaurant) => app(ManageRestaurantCatalog::class)->ensureDefaultMenu($restaurant));
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(RestaurantPlan::class, 'restaurant_plan_id');
    }

    /** @return array{version: int, plan_id: int, name: string, slug: string, description: ?string, max_menus: ?int, max_dishes: ?int, max_staff: ?int, max_qr_codes: ?int, max_custom_domains: ?int, assigned_at: string} */
    public function planSnapshot(): array
    {
        $snapshot = $this->restaurant_plan_snapshot;
        $requiredKeys = [
            'version', 'plan_id', 'name', 'slug', 'description', 'max_menus',
            'max_dishes', 'max_staff', 'max_qr_codes', 'max_custom_domains', 'assigned_at',
        ];

        if (! is_array($snapshot) || array_diff($requiredKeys, array_keys($snapshot)) !== []) {
            throw new \LogicException('A restaurant must have a complete assigned plan snapshot.');
        }

        if (! is_string($snapshot['name']) || trim($snapshot['name']) === '') {
            throw new \LogicException('A restaurant plan snapshot must include a plan name.');
        }

        foreach (['max_menus', 'max_dishes', 'max_staff', 'max_qr_codes', 'max_custom_domains'] as $limitKey) {
            if ($snapshot[$limitKey] !== null && ! is_int($snapshot[$limitKey])) {
                throw new \LogicException('A restaurant plan snapshot contains an invalid limit.');
            }
        }

        return $snapshot;
    }

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class);
    }

    public function defaultMenu(): HasOne
    {
        return $this->hasOne(Menu::class)->where('is_default', true);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(MenuCategory::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }
}
