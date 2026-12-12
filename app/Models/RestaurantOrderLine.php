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
        'submitted_quantity', 'preparing_quantity', 'ready_quantity', 'served_quantity',
        'unit_price_minor', 'line_total_minor', 'status',
    ];

    protected static function booted(): void
    {
        static::creating(function (RestaurantOrderLine $line): void {
            $line->status ??= 'submitted';

            $progressQuantity = (int) $line->submitted_quantity
                + (int) $line->preparing_quantity
                + (int) $line->ready_quantity
                + (int) $line->served_quantity;

            if ($progressQuantity !== 0 || (int) $line->quantity === 0) {
                return;
            }

            $status = in_array($line->status, ['submitted', 'preparing', 'ready', 'served'], true)
                ? $line->status
                : 'submitted';
            $line->{$status.'_quantity'} = (int) $line->quantity;
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'submitted_quantity' => 'integer',
            'preparing_quantity' => 'integer',
            'ready_quantity' => 'integer',
            'served_quantity' => 'integer',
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
