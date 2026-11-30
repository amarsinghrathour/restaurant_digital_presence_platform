<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Restaurant extends Model
{
    protected $attributes = ['currency' => 'INR'];

    protected $fillable = ['name', 'slug', 'description', 'currency', 'theme_draft', 'theme_published', 'published_at'];

    protected function casts(): array
    {
        return ['theme_draft' => 'array', 'theme_published' => 'array', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (Restaurant $restaurant) => $restaurant->qr_key = (string) Str::ulid());
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(MenuCategory::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }
}
