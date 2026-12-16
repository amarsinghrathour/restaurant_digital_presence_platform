<?php

namespace App\Models;

use App\Domain\Plans\RestaurantPlanFeatures;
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

    protected $fillable = [
        'name', 'slug', 'description', 'currency', 'theme_draft', 'theme_published', 'published_at',
        'upi_vpa', 'upi_payment_validity_minutes',
    ];

    protected function casts(): array
    {
        return [
            'theme_draft' => 'array',
            'theme_published' => 'array',
            'restaurant_plan_snapshot' => 'array',
            'feature_preferences' => 'array',
            'receipt_profile' => 'array',
            'upi_payment_validity_minutes' => 'integer',
            'plan_expires_at' => 'datetime',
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

            $assignedPlan = RestaurantPlan::query()->findOrFail($restaurant->restaurant_plan_id);
            $restaurant->restaurant_plan_snapshot = $assignedPlan->assignmentSnapshot();
            $restaurant->plan_expires_at ??= now()->addDays($assignedPlan->duration_days);
        });
        static::updating(function (Restaurant $restaurant): void {
            if ($restaurant->isDirty('restaurant_plan_id')) {
                $assignedPlan = RestaurantPlan::query()->findOrFail($restaurant->restaurant_plan_id);
                $restaurant->restaurant_plan_snapshot = $assignedPlan->assignmentSnapshot();
                $restaurant->plan_expires_at = now()->addDays($assignedPlan->duration_days);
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

    public function planChanges(): HasMany
    {
        return $this->hasMany(RestaurantPlanChange::class);
    }

    public function pendingPlanChange(): HasOne
    {
        return $this->hasOne(RestaurantPlanChange::class)->whereIn('status', ['pending', 'scheduled']);
    }

    /** @return array{version: int, plan_id: int, name: string, slug: string, description: ?string, duration_days: int, max_menus: ?int, max_dishes: ?int, max_staff: ?int, max_qr_codes: ?int, max_custom_domains: ?int, features: array<string, bool>, assigned_at: string} */
    public function planSnapshot(): array
    {
        $snapshot = $this->restaurant_plan_snapshot;
        $requiredKeys = [
            'version', 'plan_id', 'name', 'slug', 'description', 'duration_days', 'max_menus',
            'max_dishes', 'max_staff', 'max_qr_codes', 'max_custom_domains', 'assigned_at',
        ];

        if (! is_array($snapshot) || array_diff($requiredKeys, array_keys($snapshot)) !== []) {
            throw new \LogicException('A restaurant must have a complete assigned plan snapshot.');
        }

        if (! is_string($snapshot['name']) || trim($snapshot['name']) === '') {
            throw new \LogicException('A restaurant plan snapshot must include a plan name.');
        }

        if (! is_int($snapshot['duration_days']) || $snapshot['duration_days'] < 1) {
            throw new \LogicException('A restaurant plan snapshot must include a valid plan duration.');
        }

        foreach (['max_menus', 'max_dishes', 'max_staff', 'max_qr_codes', 'max_custom_domains'] as $limitKey) {
            if ($snapshot[$limitKey] !== null && ! is_int($snapshot[$limitKey])) {
                throw new \LogicException('A restaurant plan snapshot contains an invalid limit.');
            }
        }

        $snapshot['features'] = RestaurantPlanFeatures::normalize($snapshot['features'] ?? null);

        return $snapshot;
    }

    public function serviceFeatureEnabled(string $feature): bool
    {
        if (! array_key_exists($feature, RestaurantPlanFeatures::definitions())) {
            throw new \InvalidArgumentException('Unsupported restaurant service feature.');
        }

        if ($this->plan_expires_at !== null && ! $this->plan_expires_at->isFuture()) {
            return false;
        }

        $granted = $this->planSnapshot()['features'];
        $preferences = RestaurantPlanFeatures::normalize($this->feature_preferences);

        return $granted[$feature] && $preferences[$feature];
    }

    public function tables(): HasMany
    {
        return $this->hasMany(RestaurantTable::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(RestaurantOrder::class);
    }

    public function taxes(): HasMany
    {
        return $this->hasMany(RestaurantTax::class)->orderBy('position')->orderBy('id');
    }

    public function receiptFields(): HasMany
    {
        return $this->hasMany(RestaurantReceiptField::class)->orderBy('position')->orderBy('id');
    }

    public function whatsAppConnection(): HasOne
    {
        return $this->hasOne(RestaurantWhatsAppConnection::class);
    }

    public function whatsAppConsents(): HasMany
    {
        return $this->hasMany(RestaurantWhatsAppConsent::class);
    }

    public function whatsAppMessages(): HasMany
    {
        return $this->hasMany(RestaurantWhatsAppMessage::class);
    }

    public function whatsAppHandoffs(): HasMany
    {
        return $this->hasMany(RestaurantWhatsAppHandoff::class);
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
