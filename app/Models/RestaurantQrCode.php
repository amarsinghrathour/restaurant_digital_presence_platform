<?php

namespace App\Models;

use App\Domain\Restaurants\RestaurantQrDestination;
use Database\Factories\RestaurantQrCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RestaurantQrCode extends Model
{
    /** @use HasFactory<RestaurantQrCodeFactory> */
    use HasFactory;

    protected $fillable = [
        'restaurant_id', 'name', 'destination', 'menu_id', 'menu_category_id',
        'table_id', 'table_label', 'active', 'foreground', 'background', 'use_logo',
    ];

    protected $attributes = [
        'destination' => 'default_menu',
        'active' => true,
        'foreground' => '#000000',
        'background' => '#ffffff',
        'use_logo' => false,
    ];

    protected static function booted(): void
    {
        static::creating(fn (RestaurantQrCode $code) => $code->key = (string) Str::ulid());
    }

    #[Scope]
    protected function forRestaurant(Builder $query, Restaurant $restaurant): void
    {
        $query->where('restaurant_id', $restaurant->id);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class);
    }

    protected function casts(): array
    {
        return [
            'destination' => RestaurantQrDestination::class,
            'menu_id' => 'integer',
            'menu_category_id' => 'integer',
            'table_id' => 'integer',
            'active' => 'boolean',
            'use_logo' => 'boolean',
        ];
    }
}
