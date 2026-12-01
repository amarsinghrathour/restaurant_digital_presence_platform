<?php

namespace App\Models;

use App\Domain\Restaurants\ManageRestaurantCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class MenuItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'menu_category_id', 'name', 'description', 'image', 'price_minor', 'available',
        'discount_price_minor', 'food_type', 'preparation_minutes', 'bestseller', 'featured', 'allergens', 'dietary_labels',
    ];

    protected $casts = [
        'available' => 'boolean',
        'price_minor' => 'integer',
        'discount_price_minor' => 'integer',
        'preparation_minutes' => 'integer',
        'bestseller' => 'boolean',
        'featured' => 'boolean',
        'allergens' => 'array',
        'dietary_labels' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(fn (MenuItem $item) => $item->public_id = (string) Str::ulid());
        static::created(fn (MenuItem $item) => app(ManageRestaurantCatalog::class)->syncPrimaryPlacement($item));
    }

    public function placedCategories(): BelongsToMany
    {
        return $this->belongsToMany(MenuCategory::class, 'menu_category_item')->withPivot(['restaurant_id', 'position']);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(MenuItemVariant::class);
    }
}
