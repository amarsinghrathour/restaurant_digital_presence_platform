<?php

namespace App\Models;

use Database\Factories\RestaurantSiteImageFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RestaurantSiteImage extends Model
{
    /** @use HasFactory<RestaurantSiteImageFactory> */
    use HasFactory;

    public const KINDS = [
        'logo' => 'Logo',
        'cover' => 'Cover photo',
        'gallery' => 'Gallery photo',
        'category' => 'Category photo',
        'dish' => 'Dish photo',
    ];

    protected $fillable = [
        'restaurant_id', 'menu_category_id', 'menu_item_id', 'key',
        'kind', 'alt', 'width', 'height', 'position',
    ];

    protected function casts(): array
    {
        return [
            'menu_category_id' => 'integer',
            'menu_item_id' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'position' => 'integer',
        ];
    }

    #[Scope]
    protected function forRestaurant(Builder $query, Restaurant $restaurant): void
    {
        $query->where('restaurant_id', $restaurant->id);
    }

    public function publicUrl(Restaurant $restaurant): string
    {
        return route('site.media.show', [$restaurant->slug, $this->key]);
    }

    public function path(): string
    {
        return 'restaurants/'.$this->restaurant_id.'/website/'.$this->key.'.webp';
    }
}
