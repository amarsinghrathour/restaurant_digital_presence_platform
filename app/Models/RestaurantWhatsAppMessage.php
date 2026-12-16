<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantWhatsAppMessage extends Model
{
    protected $fillable = [
        'restaurant_id', 'restaurant_order_id', 'recipient', 'purpose', 'event_key',
        'template_name', 'template_parameters', 'provider_message_id', 'status',
        'attempts', 'next_attempt_at', 'sent_at', 'last_error_code',
    ];

    protected function casts(): array
    {
        return [
            'template_parameters' => 'array',
            'next_attempt_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(RestaurantOrder::class, 'restaurant_order_id');
    }
}
