<?php

namespace App\Domain\Orders;

use App\Domain\Availability\MenuAvailability;
use App\Domain\Restaurants\PublicMenuVisibility;
use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Restaurant;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderLine;
use App\Models\RestaurantTable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppendGuestRestaurantOrderItems
{
    /**
     * @param  array{menu_id: int, table_key: string, submission_token: string, items: list<array{public_id: string, quantity: int, variant_id?: int|null}>}  $input
     */
    public function __construct(
        private readonly PublicMenuVisibility $visibility,
        private readonly MenuAvailability $availability,
        private readonly CalculateRestaurantOrderTaxes $calculateTaxes,
        private readonly RecordRestaurantAudit $audit,
        private readonly RestaurantOrderLineSelectionKey $lineSelectionKey,
    ) {}

    /**
     * Append a retry-safe batch of guest-selected items to an order that has not been billed.
     * Existing line price snapshots and preparation states are left untouched.
     *
     * @param  array{menu_id: int, table_key: string, submission_token: string, items: list<array{public_id: string, quantity: int, variant_id?: int|null}>}  $input
     */
    public function __invoke(Restaurant $restaurant, RestaurantOrder $order, array $input): RestaurantOrder
    {
        $submissionToken = $input['submission_token'] ?? '';
        if (! is_string($submissionToken) || preg_match('/\A[A-Za-z0-9]{32,128}\z/', $submissionToken) !== 1) {
            throw ValidationException::withMessages(['submission_token' => 'Refresh the order and try again.']);
        }

        $itemsInput = $input['items'] ?? null;
        if (! is_array($itemsInput) || $itemsInput === [] || count($itemsInput) > 50) {
            throw ValidationException::withMessages(['items' => 'Choose between 1 and 50 dishes to add.']);
        }

        $submissionTokenHash = hash('sha256', $submissionToken);

        return DB::transaction(function () use ($restaurant, $order, $input, $itemsInput, $submissionTokenHash): RestaurantOrder {
            $currentRestaurant = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
            abort_unless($currentRestaurant->serviceFeatureEnabled('guest_ordering'), 404);

            $currentOrder = RestaurantOrder::query()
                ->where('restaurant_id', $currentRestaurant->id)
                ->lockForUpdate()
                ->findOrFail($order->id);

            $addition = DB::table('restaurant_order_additions')
                ->where('restaurant_id', $currentRestaurant->id)
                ->where('restaurant_order_id', $currentOrder->id)
                ->where('submission_token_hash', $submissionTokenHash)
                ->first();
            if ($addition !== null) {
                return $currentOrder->fresh(['lines', 'taxes']);
            }

            abort_if($currentOrder->bill_requested_at !== null, 409, 'This order is closed to new items because the bill has been requested.');
            abort_if($currentOrder->payment_status === 'paid', 409, 'This order has already been paid.');

            $tableKey = strtoupper((string) ($input['table_key'] ?? ''));
            $table = $currentRestaurant->tables()
                ->whereKey($currentOrder->restaurant_table_id)
                ->where('public_key', $tableKey)
                ->lockForUpdate()
                ->first();
            if (! $table instanceof RestaurantTable || ! $table->active) {
                throw ValidationException::withMessages(['table_key' => 'This order no longer belongs to an active table.']);
            }

            if ((int) ($input['menu_id'] ?? 0) !== (int) $currentOrder->menu_id) {
                throw ValidationException::withMessages(['menu_id' => 'Refresh the menu for this order and try again.']);
            }
            if ($currentRestaurant->currency !== $currentOrder->currency) {
                throw ValidationException::withMessages(['menu_id' => 'The restaurant currency changed. Ask staff to close this order before starting another.']);
            }

            $menu = $currentRestaurant->menus()
                ->whereKey($currentOrder->menu_id)
                ->where('enabled', true)
                ->lockForUpdate()
                ->first();
            if ($menu === null || ! $this->availability->available($currentRestaurant, $menu)) {
                throw ValidationException::withMessages(['menu_id' => 'This menu is not currently available for ordering.']);
            }

            $submittedLines = collect($itemsInput);
            if ($submittedLines->contains(fn ($line): bool => ! is_array($line) || ! is_string($line['public_id'] ?? null))) {
                throw ValidationException::withMessages(['items' => 'Refresh the menu and choose valid dishes.']);
            }
            $submittedIds = $submittedLines->pluck('public_id')->unique()->values();

            $items = $currentRestaurant->items()->whereIn('public_id', $submittedIds)
                ->lockForUpdate()->get()->keyBy('public_id');
            $candidateCategories = $menu->categories()->where('enabled', true)
                ->whereHas('placedItems', fn ($query) => $query->whereIn('menu_items.public_id', $submittedIds))
                ->orderBy('position')->orderBy('id')->lockForUpdate()->get();
            $visibleCategories = $this->visibility->categories($currentRestaurant, $candidateCategories, now());
            $placements = DB::table('menu_category_item')
                ->where('restaurant_id', $currentRestaurant->id)
                ->whereIn('menu_category_id', $visibleCategories->modelKeys())
                ->whereIn('menu_item_id', $items->modelKeys())
                ->orderBy('menu_category_id')
                ->get()
                ->groupBy('menu_item_id');
            $variants = MenuItemVariant::query()->where('restaurant_id', $currentRestaurant->id)
                ->whereIn('menu_item_id', $items->modelKeys())
                ->lockForUpdate()->get()->groupBy('menu_item_id');

            $newLines = [];
            foreach ($itemsInput as $index => $submittedLine) {
                if (! is_array($submittedLine) || ! is_string($submittedLine['public_id'] ?? null)) {
                    throw ValidationException::withMessages(['items.'.$index => 'Refresh the menu and choose a valid dish.']);
                }

                $quantity = $submittedLine['quantity'] ?? null;
                if ((! is_int($quantity) && (! is_string($quantity) || preg_match('/\A[0-9]+\z/', $quantity) !== 1))
                    || (int) $quantity < 1 || (int) $quantity > 10) {
                    throw ValidationException::withMessages(['items.'.$index.'.quantity' => 'Choose a quantity between 1 and 10.']);
                }
                $quantity = (int) $quantity;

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
                $line = [
                    'restaurant_id' => $currentRestaurant->id,
                    'restaurant_order_id' => $currentOrder->id,
                    'menu_item_id' => $item->id,
                    'menu_item_variant_id' => $variant?->id,
                    'menu_name' => $currentOrder->menu_name,
                    'category_name' => $category->name,
                    'item_name' => $item->name,
                    'variant_name' => $variant?->name,
                    'quantity' => $quantity,
                    'submitted_quantity' => $quantity,
                    'preparing_quantity' => 0,
                    'ready_quantity' => 0,
                    'served_quantity' => 0,
                    'unit_price_minor' => $unitPrice,
                    'line_total_minor' => $unitPrice * $quantity,
                    'status' => RestaurantOrderStatus::Submitted->value,
                    'status_updated_at' => now(),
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
                if (isset($newLines[$selectionKey])) {
                    $combinedQuantity = $newLines[$selectionKey]['quantity'] + $quantity;
                    if ($combinedQuantity > 10) {
                        throw ValidationException::withMessages([
                            'items.'.$index.'.quantity' => 'Choose no more than 10 of the same dish and serving size in one round.',
                        ]);
                    }

                    $newLines[$selectionKey]['quantity'] = $combinedQuantity;
                    $newLines[$selectionKey]['submitted_quantity'] = $combinedQuantity;
                    $newLines[$selectionKey]['line_total_minor'] = $unitPrice * $combinedQuantity;
                } else {
                    $newLines[$selectionKey] = $line;
                }
            }

            $existingLines = $currentOrder->lines()->lockForUpdate()->get();
            $lineCount = 0;
            $addedQuantity = 0;
            foreach ($newLines as $selectionKey => $additionLine) {
                $matchingLines = $existingLines->filter(fn (RestaurantOrderLine $line): bool => $this->lineSelectionKey->make(
                    (int) $line->menu_item_id,
                    $line->menu_item_variant_id === null ? null : (int) $line->menu_item_variant_id,
                    $line->item_name,
                    $line->variant_name,
                    $line->category_name,
                    (int) $line->unit_price_minor,
                ) === $selectionKey)->values();
                $matchingLine = $matchingLines->isNotEmpty()
                    ? $this->consolidateMatchingLines($matchingLines)
                    : null;

                if ($matchingLine !== null) {
                    $combinedQuantity = (int) $matchingLine->quantity + $additionLine['quantity'];
                    if ($combinedQuantity > 65535) {
                        throw ValidationException::withMessages(['items' => 'This order has reached the maximum quantity for a dish serving.']);
                    }

                    $matchingLine->forceFill([
                        'quantity' => $combinedQuantity,
                        'submitted_quantity' => (int) $matchingLine->submitted_quantity + $additionLine['quantity'],
                        'line_total_minor' => (int) $matchingLine->line_total_minor + $additionLine['line_total_minor'],
                        'status' => $this->lineStatus(
                            (int) $matchingLine->submitted_quantity + $additionLine['quantity'],
                            (int) $matchingLine->preparing_quantity,
                            (int) $matchingLine->ready_quantity,
                            (int) $matchingLine->served_quantity,
                        )->value,
                        'status_updated_at' => now(),
                    ])->save();
                } else {
                    $matchingLine = $currentOrder->lines()->create($additionLine);
                    $existingLines->push($matchingLine);
                }

                $lineCount++;
                $addedQuantity += $additionLine['quantity'];
            }

            $taxSnapshots = $currentOrder->taxes()->lockForUpdate()->get();
            $taxDefinitions = $taxSnapshots->map(fn ($tax): object => (object) [
                'key' => $tax->key,
                'label' => $tax->label,
                'rate_basis_points' => $tax->rate_basis_points,
            ]);
            $taxMode = $currentOrder->tax_mode ?: 'inclusive';
            $subtotal = (int) DB::table('restaurant_order_lines')
                ->where('restaurant_id', $currentRestaurant->id)
                ->where('restaurant_order_id', $currentOrder->id)
                ->sum('line_total_minor');
            $taxCalculation = ($this->calculateTaxes)($subtotal, $taxMode, $taxDefinitions);
            $allLines = $currentOrder->lines()->get();
            $aggregateStatus = $this->aggregateStatus($allLines->all());
            $now = now();

            DB::table('restaurant_order_additions')->insert([
                'restaurant_id' => $currentRestaurant->id,
                'restaurant_order_id' => $currentOrder->id,
                'submission_token_hash' => $submissionTokenHash,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $currentOrder->taxes()->delete();
            $currentOrder->taxes()->createMany(array_map(
                fn (array $tax): array => ['restaurant_id' => $currentRestaurant->id, ...$tax],
                $taxCalculation['taxes'],
            ));
            $currentOrder->forceFill([
                'status' => $aggregateStatus->value,
                'status_updated_at' => $now,
                'subtotal_minor' => $subtotal,
                'tax_total_minor' => $taxCalculation['tax_total_minor'],
                'total_minor' => $taxCalculation['grand_total_minor'],
                'grand_total_minor' => $taxCalculation['grand_total_minor'],
                'payment_status' => $taxCalculation['grand_total_minor'] > 0
                    ? ($currentOrder->payment_status === 'not_required' ? 'unpaid' : $currentOrder->payment_status)
                    : 'not_required',
            ])->save();

            ($this->audit)($currentRestaurant, null, 'order.items_added', [
                'order_id' => $currentOrder->id,
                'line_count' => $lineCount,
                'quantity_added' => $addedQuantity,
                'submission_token_digest' => $submissionTokenHash,
            ]);

            return $currentOrder->fresh(['lines', 'taxes']);
        }, attempts: 3);
    }

    /** @param list<RestaurantOrderLine> $lines */
    private function aggregateStatus(array $lines): RestaurantOrderStatus
    {
        if ($lines !== [] && collect($lines)->every(fn ($line): bool => (int) $line->served_quantity === (int) $line->quantity)) {
            return RestaurantOrderStatus::Served;
        }

        foreach ($lines as $line) {
            if ((int) $line->preparing_quantity > 0) {
                return RestaurantOrderStatus::Preparing;
            }
        }

        foreach ($lines as $line) {
            if ((int) $line->submitted_quantity > 0) {
                return RestaurantOrderStatus::Submitted;
            }
        }

        if ($lines !== [] && collect($lines)->every(fn ($line): bool => (int) $line->ready_quantity + (int) $line->served_quantity === (int) $line->quantity)) {
            return RestaurantOrderStatus::Ready;
        }

        return RestaurantOrderStatus::Submitted;
    }

    private function lineStatus(int $submitted, int $preparing, int $ready, int $served): RestaurantOrderStatus
    {
        return match (true) {
            $submitted > 0 => RestaurantOrderStatus::Submitted,
            $preparing > 0 => RestaurantOrderStatus::Preparing,
            $ready > 0 => RestaurantOrderStatus::Ready,
            default => RestaurantOrderStatus::Served,
        };
    }

    /** @param Collection<int, RestaurantOrderLine> $matchingLines */
    private function consolidateMatchingLines(Collection $matchingLines): RestaurantOrderLine
    {
        /** @var RestaurantOrderLine $canonicalLine */
        $canonicalLine = $matchingLines->first();
        if ($matchingLines->count() === 1) {
            return $canonicalLine;
        }

        $quantities = [
            'quantity' => 0,
            'submitted_quantity' => 0,
            'preparing_quantity' => 0,
            'ready_quantity' => 0,
            'served_quantity' => 0,
            'line_total_minor' => 0,
        ];
        foreach ($matchingLines as $line) {
            foreach (array_keys($quantities) as $column) {
                $quantities[$column] += (int) $line->{$column};
            }
        }
        if ($quantities['quantity'] > 65535) {
            throw ValidationException::withMessages(['items' => 'This order has reached the maximum quantity for a dish serving.']);
        }

        $canonicalLine->forceFill([
            ...$quantities,
            'status' => $this->lineStatus(
                $quantities['submitted_quantity'],
                $quantities['preparing_quantity'],
                $quantities['ready_quantity'],
                $quantities['served_quantity'],
            )->value,
            'status_updated_at' => now(),
        ])->save();

        foreach ($matchingLines->skip(1) as $duplicateLine) {
            DB::table('restaurant_order_status_events')
                ->where('restaurant_id', $canonicalLine->restaurant_id)
                ->where('restaurant_order_id', $canonicalLine->restaurant_order_id)
                ->where('restaurant_order_line_id', $duplicateLine->id)
                ->update(['restaurant_order_line_id' => $canonicalLine->id]);
            $duplicateLine->delete();
        }

        return $canonicalLine;
    }
}
