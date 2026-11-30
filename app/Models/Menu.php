<?php

namespace App\Models;

use Database\Factories\MenuFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Menu extends Model
{
    /** @use HasFactory<MenuFactory> */
    use HasFactory;

    protected $attributes = ['enabled' => true, 'is_default' => false, 'position' => 0];

    protected $fillable = ['name', 'slug', 'enabled', 'position'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'is_default' => 'boolean', 'position' => 'integer'];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(MenuCategory::class);
    }
}
