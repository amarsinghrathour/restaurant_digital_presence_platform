<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantTax extends Model
{
    protected $fillable = ['restaurant_id', 'key', 'label', 'rate_basis_points', 'active', 'position'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rate_basis_points' => 'integer', 'active' => 'boolean', 'position' => 'integer'];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
