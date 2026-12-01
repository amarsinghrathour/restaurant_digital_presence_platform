<?php

namespace App\Models;

use App\Domain\Restaurants\RestaurantPageType;
use Database\Factories\RestaurantSitePageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['restaurant_id', 'type', 'enabled', 'position', 'title', 'body'])]
class RestaurantSitePage extends Model
{
    /** @use HasFactory<RestaurantSitePageFactory> */
    use HasFactory;

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    protected function casts(): array
    {
        return [
            'type' => RestaurantPageType::class,
            'enabled' => 'boolean',
            'position' => 'integer',
        ];
    }
}
