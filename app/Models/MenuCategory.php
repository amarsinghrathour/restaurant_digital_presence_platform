<?php

namespace App\Models;

use App\Domain\Restaurants\ManageRestaurantCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuCategory extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'position', 'enabled', 'menu_id', 'description'];

    protected $casts = ['enabled' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (MenuCategory $category): void {
            if ($category->menu_id === null) {
                $restaurant = $category->restaurant()->firstOrFail();
                $category->menu_id = app(ManageRestaurantCatalog::class)->ensureDefaultMenu($restaurant)->getKey();
            }

            if ($category->restaurant_id === null) {
                $category->restaurant_id = $category->menu()->firstOrFail()->restaurant_id;
            }
        });
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function placedItems(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class, 'menu_category_item')
            ->withPivot(['restaurant_id', 'position'])->orderByPivot('position')->orderBy('menu_items.id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }
}
