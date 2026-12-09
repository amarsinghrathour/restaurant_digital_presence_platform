<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantReceiptField extends Model
{
    protected $fillable = ['restaurant_id', 'key', 'label', 'value', 'active', 'position'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['active' => 'boolean', 'position' => 'integer'];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
