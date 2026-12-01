<?php

namespace App\Models;

use Database\Factories\ThemePublicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['restaurant_id', 'revision', 'configuration', 'description', 'published_by', 'restored_from_id'])]
class ThemePublication extends Model
{
    /** @use HasFactory<ThemePublicationFactory> */
    use HasFactory;

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    protected function casts(): array
    {
        return [
            'configuration' => 'array',
            'revision' => 'integer',
        ];
    }
}
