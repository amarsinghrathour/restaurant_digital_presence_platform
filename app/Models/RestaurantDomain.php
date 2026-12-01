<?php

namespace App\Models;

use Database\Factories\RestaurantDomainFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantDomain extends Model
{
    /** @use HasFactory<RestaurantDomainFactory> */
    use HasFactory;

    protected $fillable = [
        'restaurant_id', 'domain', 'verification_value_hash', 'verified_at', 'tls_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'tls_verified_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
