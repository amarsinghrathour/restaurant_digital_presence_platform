<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantOrderTax extends Model
{
    protected $fillable = [
        'restaurant_id', 'restaurant_order_id', 'key', 'label', 'rate_basis_points', 'taxable_minor', 'amount_minor',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rate_basis_points' => 'integer',
            'taxable_minor' => 'integer',
            'amount_minor' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(RestaurantOrder::class, 'restaurant_order_id');
    }
}
