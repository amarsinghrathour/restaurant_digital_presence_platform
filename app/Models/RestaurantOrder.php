<?php

namespace App\Models;

use Database\Factories\RestaurantOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class RestaurantOrder extends Model
{
    /** @use HasFactory<RestaurantOrderFactory> */
    use HasFactory;

    protected $fillable = [
        'restaurant_id', 'restaurant_table_id', 'menu_id', 'order_number', 'request_token_hash', 'status',
        'restaurant_name', 'menu_name', 'table_name', 'currency', 'subtotal_minor', 'total_minor', 'placed_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (RestaurantOrder $order): void {
            $order->order_number ??= (string) Str::ulid();
            $order->status ??= 'submitted';
            $order->placed_at ??= now();
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'subtotal_minor' => 'integer',
            'total_minor' => 'integer',
            'placed_at' => 'immutable_datetime',
            'status_updated_at' => 'immutable_datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'restaurant_table_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RestaurantOrderLine::class)->orderBy('id');
    }
}
