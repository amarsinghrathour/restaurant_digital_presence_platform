<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuCategory extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'position', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];

    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }
}
