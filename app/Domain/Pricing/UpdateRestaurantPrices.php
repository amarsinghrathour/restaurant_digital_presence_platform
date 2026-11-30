<?php

namespace App\Domain\Pricing;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateRestaurantPrices
{
    public function updateBase(Restaurant $restaurant, User $actor, int $itemId, int $priceMinor): void
    {
        DB::transaction(function () use ($restaurant, $actor, $itemId, $priceMinor): void {
            $item = $this->lockItem($restaurant, $itemId);
            $this->persist($item, new Price($priceMinor, $item->discount_price_minor), $actor->getKey(), 'manual');
        });
    }

    public function recordInitialBase(Restaurant $restaurant, User $actor, MenuItem $item): void
    {
        abort_unless((int) $item->restaurant_id === $restaurant->getKey(), 404);
        $price = new Price($item->price_minor, $item->discount_price_minor);
        $this->record($item, $price, null, null, $actor->getKey(), 'created');
    }

    public function setPrice(Restaurant $restaurant, User $actor, string $key, Price $price): void
    {
        DB::transaction(function () use ($restaurant, $actor, $key, $price): void {
            $this->persist($this->lockTarget($restaurant, $key), $price, $actor->getKey(), 'manual');
        });
    }

    public function createVariant(Restaurant $restaurant, User $actor, int $itemId, string $name, Price $price): MenuItemVariant
    {
        return DB::transaction(function () use ($restaurant, $actor, $itemId, $name, $price): MenuItemVariant {
            $item = $this->lockItem($restaurant, $itemId);
            $variant = new MenuItemVariant([
                'name' => $name,
                'price_minor' => $price->regular,
                'discount_price_minor' => $price->discount,
            ]);
            $variant->restaurant_id = $restaurant->getKey();
            $variant->menu_item_id = $item->getKey();
            $variant->save();
            $this->record($variant, $price, null, null, $actor->getKey(), 'created');

            return $variant;
        });
    }

    public function archiveVariant(Restaurant $restaurant, string $key): void
    {
        DB::transaction(function () use ($restaurant, $key): void {
            $variant = $this->lockTarget($restaurant, $key);
            abort_unless($variant instanceof MenuItemVariant, 404);
            $variant->delete();
        });
    }

    /** @param list<string> $keys */
    public function bulk(Restaurant $restaurant, User $actor, array $keys, string $mode, int $adjustment): void
    {
        sort($keys, SORT_STRING);
        DB::transaction(function () use ($restaurant, $actor, $keys, $mode, $adjustment): void {
            foreach ($keys as $key) {
                $target = $this->lockTarget($restaurant, $key);
                $price = new Price($target->price_minor, $target->discount_price_minor);
                $this->persist($target, $price->adjusted($mode, $adjustment), $actor->getKey(), 'bulk');
            }
        }, attempts: 3);
    }

    public function schedule(Restaurant $restaurant, User $actor, string $key, Price $price, CarbonInterface $effectiveAt): void
    {
        DB::transaction(function () use ($restaurant, $actor, $key, $price, $effectiveAt): void {
            $target = $this->lockTarget($restaurant, $key);
            if (! $effectiveAt->isAfter(now())) {
                throw ValidationException::withMessages(['effective_at' => 'Choose a time in the future.']);
            }

            DB::table('menu_scheduled_prices')->insert($this->targetColumns($target) + [
                'price_minor' => $price->regular,
                'discount_price_minor' => $price->discount,
                'created_by' => $actor->getKey(),
                'effective_at' => $effectiveAt->toImmutable()->setTimezone(config('app.timezone')),
                'created_at' => now(),
            ]);
        });
    }

    public function cancelSchedule(Restaurant $restaurant, int $scheduleId): void
    {
        $affected = DB::table('menu_scheduled_prices')->where('restaurant_id', $restaurant->getKey())
            ->where('id', $scheduleId)->where('status', 'pending')->update([
                'status' => 'cancelled',
                'processed_at' => now(),
            ]);

        abort_unless($affected === 1, 404);
    }

    public function activateDueForItem(int $restaurantId, int $itemId, CarbonInterface $asOf): int
    {
        return DB::transaction(function () use ($restaurantId, $itemId, $asOf): int {
            $item = MenuItem::withTrashed()->where('restaurant_id', $restaurantId)->whereKey($itemId)
                ->lockForUpdate()->firstOrFail();
            $due = DB::table('menu_scheduled_prices')->where('restaurant_id', $restaurantId)
                ->where('menu_item_id', $itemId)->where('status', 'pending')->where('effective_at', '<=', $asOf)
                ->orderBy('effective_at')->orderBy('id')->lockForUpdate()->get();

            $activated = 0;
            foreach ($due as $schedule) {
                $target = $schedule->menu_item_variant_id === null
                    ? $item
                    : $this->variantQuery($item)->withTrashed()->findOrFail($schedule->menu_item_variant_id);

                $active = ! $item->trashed() && ! $target->trashed();
                if ($active) {
                    $price = new Price($schedule->price_minor, $schedule->discount_price_minor);
                    $this->persist($target, $price, $schedule->created_by, 'scheduled');
                    $activated++;
                }

                DB::table('menu_scheduled_prices')->where('id', $schedule->id)->update([
                    'status' => $active ? 'activated' : 'skipped',
                    'processed_at' => $asOf,
                ]);
            }

            return $activated;
        }, attempts: 3);
    }

    private function persist(MenuItem|MenuItemVariant $target, Price $price, ?int $actorId, string $source): void
    {
        $previousPrice = $target->price_minor;
        $previousDiscount = $target->discount_price_minor;
        if ($price->regular === $previousPrice && $price->discount === $previousDiscount) {
            return;
        }

        $target->forceFill([
            'price_minor' => $price->regular,
            'discount_price_minor' => $price->discount,
        ])->save();
        $this->record($target, $price, $previousPrice, $previousDiscount, $actorId, $source);
    }

    private function record(MenuItem|MenuItemVariant $target, Price $price, ?int $previousPrice, ?int $previousDiscount, ?int $actorId, string $source): void
    {
        DB::table('menu_price_changes')->insert($this->targetColumns($target) + [
            'changed_by' => $actorId,
            'previous_price_minor' => $previousPrice,
            'previous_discount_price_minor' => $previousDiscount,
            'price_minor' => $price->regular,
            'discount_price_minor' => $price->discount,
            'source' => $source,
            'created_at' => now(),
        ]);
    }

    /** @return array{restaurant_id: int, menu_item_id: int, menu_item_variant_id: int|null} */
    private function targetColumns(MenuItem|MenuItemVariant $target): array
    {
        return [
            'restaurant_id' => $target->restaurant_id,
            'menu_item_id' => $target instanceof MenuItem ? $target->getKey() : $target->menu_item_id,
            'menu_item_variant_id' => $target instanceof MenuItemVariant ? $target->getKey() : null,
        ];
    }

    private function lockItem(Restaurant $restaurant, int $itemId): MenuItem
    {
        return $restaurant->items()->lockForUpdate()->findOrFail($itemId);
    }

    private function lockTarget(Restaurant $restaurant, string $key): MenuItem|MenuItemVariant
    {
        [$itemId, $variantId] = array_pad(explode(':', $key, 2), 2, null);
        $item = $this->lockItem($restaurant, (int) $itemId);

        return $variantId === null
            ? $item
            : $this->variantQuery($item)->lockForUpdate()->findOrFail((int) $variantId);
    }

    /** @return Builder<MenuItemVariant> */
    private function variantQuery(MenuItem $item): Builder
    {
        return MenuItemVariant::where('restaurant_id', $item->restaurant_id)->where('menu_item_id', $item->getKey());
    }
}
