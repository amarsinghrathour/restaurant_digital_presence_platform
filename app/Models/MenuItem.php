<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuItem extends Model
{
    use SoftDeletes;

    protected $fillable = ['menu_category_id', 'name', 'description', 'image', 'price_minor', 'available'];

    protected $casts = ['available' => 'boolean', 'price_minor' => 'integer'];
}
