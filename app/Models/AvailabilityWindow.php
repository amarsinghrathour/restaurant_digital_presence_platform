<?php

namespace App\Models;

use Database\Factories\AvailabilityWindowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['restaurant_id', 'menu_id', 'menu_category_id', 'iso_weekday', 'local_date', 'starts_at_minute', 'ends_at_minute'])]
class AvailabilityWindow extends Model
{
    /** @use HasFactory<AvailabilityWindowFactory> */
    use HasFactory;

    public function isClosure(): bool
    {
        return $this->starts_at_minute === null || $this->ends_at_minute === null;
    }

    public function isOvernight(): bool
    {
        return ! $this->isClosure() && $this->ends_at_minute < $this->starts_at_minute;
    }

    protected function casts(): array
    {
        return [
            'iso_weekday' => 'integer',
            'starts_at_minute' => 'integer',
            'ends_at_minute' => 'integer',
        ];
    }
}
