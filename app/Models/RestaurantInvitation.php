<?php

namespace App\Models;

use App\Domain\Restaurants\RestaurantRole;
use Database\Factories\RestaurantInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['restaurant_id', 'invited_by', 'email', 'role', 'token_digest', 'expires_at', 'accepted_at', 'revoked_at'])]
#[Hidden(['token_digest'])]
class RestaurantInvitation extends Model
{
    /** @use HasFactory<RestaurantInvitationFactory> */
    use HasFactory;

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function isRedeemable(): bool
    {
        return $this->accepted_at === null
            && $this->revoked_at === null
            && $this->expires_at->isFuture();
    }

    protected function casts(): array
    {
        return [
            'role' => RestaurantRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
