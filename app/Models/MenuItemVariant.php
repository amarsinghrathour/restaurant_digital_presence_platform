<?php

namespace App\Models;

use Database\Factories\MenuItemVariantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuItemVariant extends Model
{
    /** @use HasFactory<MenuItemVariantFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'price_minor', 'discount_price_minor'];

    protected $casts = ['price_minor' => 'integer', 'discount_price_minor' => 'integer'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'menu_item_id');
    }
}
