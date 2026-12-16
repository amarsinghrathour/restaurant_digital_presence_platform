<?php

namespace App\Domain\Orders;

use App\Domain\Availability\MenuAvailability;
use App\Domain\Restaurants\PublicMenuVisibility;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Restaurant;
use App\Models\RestaurantOrder;
use App\Models\RestaurantWhatsAppConsent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PlaceGuestRestaurantOrder
{
    public function __construct(
        private readonly PublicMenuVisibility $visibility,
        private readonly MenuAvailability $availability,
        private readonly CalculateRestaurantOrderTaxes $calculateTaxes,
        private readonly RestaurantOrderLineSelectionKey $lineSelectionKey,
    ) {}

    /**
     * @param  array{menu_id: int, table_key: string, request_token: string, items: list<array{public_id: string, quantity: int, variant_id?: int|null}>}  $input
     */
    public function __invoke(Restaurant $restaurant, array $input): RestaurantOrder
    {
        $requestTokenHash = hash('sha256', $input['request_token']);

        try {
            return DB::transaction(function () use ($restaurant, $input, $requestTokenHash): RestaurantOrder {
                $currentRestaurant = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
                $existingOrder = RestaurantOrder::query()->where('request_token_hash', $requestTokenHash)->first();
                if ($existingOrder !== null) {
                    if ($existingOrder->restaurant_id !== $currentRestaurant->id) {
                        throw ValidationException::withMessages(['request_token' => 'This request token has already been used. Refresh the menu and try again.']);
                    }

                    return $existingOrder;
                }

                abort_unless($currentRestaurant->serviceFeatureEnabled('guest_ordering'), 404);

                $table = $currentRestaurant->tables()->where('public_key', strtoupper($input['table_key']))
                    ->lockForUpdate()->first();
                if ($table === null || ! $table->active) {
                    throw ValidationException::withMessages(['table_key' => 'Choose an active table in this restaurant.']);
                }

                $menu = $currentRestaurant->menus()->whereKey($input['menu_id'])->where('enabled', true)
                    ->lockForUpdate()->first();
                if ($menu === null || ! $this->availability->available($currentRestaurant, $menu)) {
                    throw ValidationException::withMessages(['menu_id' => 'This menu is not currently available for ordering.']);
                }

                $submittedIds = collect($input['items'])->pluck('public_id')->unique()->values();
                $items = $currentRestaurant->items()->whereIn('public_id', $submittedIds)
                    ->lockForUpdate()->get()->keyBy('public_id');
                $candidateCategories = $menu->categories()->where('enabled', true)
                    ->whereHas('placedItems', fn ($query) => $query->whereIn('menu_items.public_id', $submittedIds))
                    ->with('placedItems')->orderBy('position')->orderBy('id')->lockForUpdate()->get();
                $visibleCategories = $this->visibility->categories($currentRestaurant, $candidateCategories, now());
                $visibleCategoryIds = $visibleCategories->modelKeys();
                $placements = DB::table('menu_category_item')->where('restaurant_id', $currentRestaurant->id)
                    ->whereIn('menu_category_id', $visibleCategoryIds)->whereIn('menu_item_id', $items->modelKeys())
                    ->orderBy('menu_category_id')->get()->groupBy('menu_item_id');
                $variants = MenuItemVariant::query()->where('restaurant_id', $currentRestaurant->id)
                    ->whereIn('menu_item_id', $items->modelKeys())->lockForUpdate()->get()->groupBy('menu_item_id');

                $lines = [];
                $subtotal = 0;
                foreach ($input['items'] as $index => $submittedLine) {
                    $item = $items->get($submittedLine['public_id']);
                    if (! $item instanceof MenuItem || ! $item->available) {
                        throw ValidationException::withMessages([
                            'items.'.$index.'.public_id' => 'One of these dishes is no longer available. Refresh the menu and try again.',
                        ]);
                    }

                    $placement = $placements->get($item->id)?->first();
                    $category = $placement === null ? null : $visibleCategories->firstWhere('id', $placement->menu_category_id);
                    if (! $category instanceof MenuCategory) {
                        throw ValidationException::withMessages([
                            'items.'.$index.'.public_id' => 'One of these dishes is not on this available menu. Refresh the menu and try again.',
                        ]);
                    }

                    $itemVariants = $variants->get($item->id, collect());
                    $variant = null;
                    if (isset($submittedLine['variant_id'])) {
                        $variant = $itemVariants->firstWhere('id', $submittedLine['variant_id']);
                        if (! $variant instanceof MenuItemVariant) {
                            throw ValidationException::withMessages([
                                'items.'.$index.'.variant_id' => 'Choose a valid serving size for this dish.',
                            ]);
                        }
                    } elseif ($itemVariants->isNotEmpty()) {
                        throw ValidationException::withMessages([
                            'items.'.$index.'.variant_id' => 'Choose a serving size for this dish.',
                        ]);
                    }

                    $unitPrice = $variant?->discount_price_minor ?? $variant?->price_minor
                        ?? $item->discount_price_minor ?? $item->price_minor;
                    $quantity = $submittedLine['quantity'];
                    $lineTotal = $unitPrice * $quantity;
                    $subtotal += $lineTotal;
                    $line = [
                        'restaurant_id' => $currentRestaurant->id,
                        'menu_item_id' => $item->id,
                        'menu_item_variant_id' => $variant?->id,
                        'menu_name' => $menu->name,
                        'category_name' => $category->name,
                        'item_name' => $item->name,
                        'variant_name' => $variant?->name,
                        'quantity' => $quantity,
                        'submitted_quantity' => $quantity,
                        'preparing_quantity' => 0,
                        'ready_quantity' => 0,
                        'served_quantity' => 0,
                        'unit_price_minor' => $unitPrice,
                        'line_total_minor' => $lineTotal,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    $selectionKey = $this->lineSelectionKey->make(
                        $item->id,
                        $variant?->id,
                        $item->name,
                        $variant?->name,
                        $category->name,
                        $unitPrice,
                    );
                    if (isset($lines[$selectionKey])) {
                        $combinedQuantity = $lines[$selectionKey]['quantity'] + $quantity;
                        if ($combinedQuantity > 10) {
                            throw ValidationException::withMessages([
                                'items.'.$index.'.quantity' => 'Choose no more than 10 of the same dish and serving size in one order.',
                            ]);
                        }

                        $lines[$selectionKey]['quantity'] = $combinedQuantity;
                        $lines[$selectionKey]['submitted_quantity'] = $combinedQuantity;
                        $lines[$selectionKey]['line_total_minor'] = $unitPrice * $combinedQuantity;
                    } else {
                        $lines[$selectionKey] = $line;
                    }
                }

                $receiptsEnabled = $currentRestaurant->serviceFeatureEnabled('order_receipts');
                $taxMode = $receiptsEnabled ? ($currentRestaurant->receipt_tax_mode ?: 'inclusive') : 'inclusive';
                $taxDefinitions = $receiptsEnabled
                    ? $currentRestaurant->taxes()->where('active', true)->lockForUpdate()->get()
                    : collect();
                $taxCalculation = ($this->calculateTaxes)($subtotal, $taxMode, $taxDefinitions);
                $receiptFields = $receiptsEnabled
                    ? $currentRestaurant->receiptFields()->where('active', true)->lockForUpdate()->get()
                        ->map(fn ($field): array => ['key' => $field->key, 'label' => $field->label, 'value' => $field->value])
                        ->all()
                    : [];

                $upiVpa = $currentRestaurant->currency === 'INR' ? trim((string) $currentRestaurant->upi_vpa) : '';
                $placedAt = now();

                $order = $currentRestaurant->orders()->create([
                    'restaurant_table_id' => $table->id,
                    'menu_id' => $menu->id,
                    'order_number' => (string) Str::ulid(),
                    'display_number' => app(AllocateRestaurantOrderDisplayNumber::class)($currentRestaurant, $placedAt),
                    'request_token_hash' => $requestTokenHash,
                    'status' => 'submitted',
                    'restaurant_name' => $currentRestaurant->name,
                    'menu_name' => $menu->name,
                    'table_name' => $table->name,
                    'customer_phone_e164' => $input['customer_phone_e164'] ?? null,
                    'whatsapp_order_updates_opt_in' => (bool) ($input['whatsapp_order_updates_opt_in'] ?? false),
                    'currency' => $currentRestaurant->currency,
                    'payment_method' => 'at_restaurant',
                    'payment_status' => $taxCalculation['grand_total_minor'] > 0 ? 'unpaid' : 'not_required',
                    'upi_vpa_snapshot' => $upiVpa !== '' ? $upiVpa : null,
                    'upi_payee_name_snapshot' => $upiVpa !== '' ? $currentRestaurant->name : null,
                    'payment_validity_minutes_snapshot' => $upiVpa !== '' ? (int) $currentRestaurant->upi_payment_validity_minutes : null,
                    'payment_due_at' => null,
                    'subtotal_minor' => $subtotal,
                    'total_minor' => $taxCalculation['grand_total_minor'],
                    'tax_mode' => $taxMode,
                    'tax_total_minor' => $taxCalculation['tax_total_minor'],
                    'grand_total_minor' => $taxCalculation['grand_total_minor'],
                    'receipt_fields_snapshot' => $receiptFields,
                    'invoice_profile_snapshot' => $receiptsEnabled ? ($currentRestaurant->receipt_profile ?? []) : [],
                    'placed_at' => $placedAt,
                ]);
                $order->lines()->createMany(array_values($lines));
                $order->taxes()->createMany(array_map(
                    fn (array $tax): array => ['restaurant_id' => $currentRestaurant->id, ...$tax],
                    $taxCalculation['taxes'],
                ));

                if ($order->whatsapp_order_updates_opt_in && filled($order->customer_phone_e164)) {
                    RestaurantWhatsAppConsent::query()->create([
                        'restaurant_id' => $currentRestaurant->id,
                        'restaurant_order_id' => $order->id,
                        'phone_number' => $order->customer_phone_e164,
                        'purpose' => 'order_updates',
                        'action' => 'granted',
                        'notice_version' => 'wa-order-updates-v1',
                        'source' => 'guest_checkout',
                        'occurred_at' => now(),
                    ]);
                }

                return $order;
            }, 3);
        } catch (QueryException $exception) {
            $existingOrder = RestaurantOrder::query()->where('request_token_hash', $requestTokenHash)->first();
            if ($existingOrder === null) {
                throw $exception;
            }

            if ($existingOrder->restaurant_id !== $restaurant->id) {
                throw ValidationException::withMessages(['request_token' => 'This request token has already been used. Refresh the menu and try again.']);
            }

            return $existingOrder;
        }
    }
}
