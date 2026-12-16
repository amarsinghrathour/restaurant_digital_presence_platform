<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantWhatsAppConnection extends Model
{
    protected $fillable = [
        'restaurant_id', 'business_account_id', 'phone_number_id', 'business_name',
        'display_phone_number', 'access_token', 'status', 'connected_at',
        'token_expires_at', 'last_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'connected_at' => 'datetime',
            'token_expires_at' => 'datetime',
            'last_verified_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
