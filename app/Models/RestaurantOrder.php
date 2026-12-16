<?php

namespace App\Models;

use Database\Factories\RestaurantOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class RestaurantOrder extends Model
{
    /** @use HasFactory<RestaurantOrderFactory> */
    use HasFactory;

    protected $fillable = [
        'restaurant_id', 'restaurant_table_id', 'menu_id', 'order_number', 'display_number', 'request_token_hash', 'status',
        'restaurant_name', 'menu_name', 'table_name', 'customer_phone_e164', 'whatsapp_order_updates_opt_in', 'currency', 'subtotal_minor', 'total_minor', 'placed_at',
        'tax_mode', 'tax_total_minor', 'grand_total_minor', 'receipt_fields_snapshot', 'invoice_profile_snapshot',
        'payment_method', 'payment_status', 'upi_vpa_snapshot', 'upi_payee_name_snapshot', 'payment_due_at',
        'bill_requested_at', 'payment_confirmed_at', 'payment_confirmed_by_user_id', 'payment_reference',
        'payment_evidence_path', 'payment_evidence_uploaded_at', 'payment_validity_minutes_snapshot',
    ];

    protected static function booted(): void
    {
        static::creating(function (RestaurantOrder $order): void {
            $order->order_number ??= (string) Str::ulid();
            $order->status ??= 'submitted';
            $order->placed_at ??= now();
            $order->grand_total_minor ??= $order->total_minor;
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'subtotal_minor' => 'integer',
            'whatsapp_order_updates_opt_in' => 'boolean',
            'total_minor' => 'integer',
            'tax_total_minor' => 'integer',
            'grand_total_minor' => 'integer',
            'payment_confirmed_by_user_id' => 'integer',
            'receipt_fields_snapshot' => 'array',
            'invoice_profile_snapshot' => 'array',
            'payment_due_at' => 'immutable_datetime',
            'bill_requested_at' => 'immutable_datetime',
            'payment_confirmed_at' => 'immutable_datetime',
            'payment_evidence_uploaded_at' => 'immutable_datetime',
            'payment_validity_minutes_snapshot' => 'integer',
            'placed_at' => 'immutable_datetime',
            'status_updated_at' => 'immutable_datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'restaurant_table_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RestaurantOrderLine::class)->orderBy('id');
    }

    public function taxes(): HasMany
    {
        return $this->hasMany(RestaurantOrderTax::class, 'restaurant_order_id')->orderBy('id');
    }

    public function paymentConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_confirmed_by_user_id');
    }
}
