<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantWhatsAppConsent extends Model
{
    protected $fillable = [
        'restaurant_id', 'restaurant_order_id', 'phone_number', 'purpose', 'action',
        'notice_version', 'source', 'occurred_at',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
