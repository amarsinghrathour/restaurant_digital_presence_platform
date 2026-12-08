<?php

namespace App\Models;

use Database\Factories\RestaurantOrderLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantOrderLine extends Model
{
    /** @use HasFactory<RestaurantOrderLineFactory> */
    use HasFactory;

    protected $fillable = [
        'restaurant_id', 'restaurant_order_id', 'menu_item_id', 'menu_item_variant_id',
        'menu_name', 'category_name', 'item_name', 'variant_name', 'quantity',
        'unit_price_minor', 'line_total_minor', 'status',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_minor' => 'integer',
            'line_total_minor' => 'integer',
            'status_updated_at' => 'immutable_datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(RestaurantOrder::class, 'restaurant_order_id');
    }
}
