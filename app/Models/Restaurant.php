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
        return ['theme_draft' => 'array', 'theme_published' => 'array', 'published_at' => 'datetime'];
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
