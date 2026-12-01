<?php

namespace App\Models;

use Database\Factories\RestaurantSiteProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'restaurant_id',
    'intro',
    'address',
    'phone',
    'whatsapp',
    'email',
    'map_url',
    'reservation_url',
    'opening_hours',
    'social_links',
    'amenities',
    'cuisines',
    'payment_methods',
])]
class RestaurantSiteProfile extends Model
{
    /** @use HasFactory<RestaurantSiteProfileFactory> */
    use HasFactory;

    public const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    public const SOCIAL_NETWORKS = ['instagram', 'facebook', 'website', 'youtube', 'x'];

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    protected function casts(): array
    {
        return [
            'opening_hours' => 'array',
            'social_links' => 'array',
            'amenities' => 'array',
            'cuisines' => 'array',
            'payment_methods' => 'array',
        ];
    }
}
