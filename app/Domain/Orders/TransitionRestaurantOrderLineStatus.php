<?php

namespace App\Domain\Orders;

use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\Restaurant;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TransitionRestaurantOrderLineStatus
{
    public function __construct(private readonly RecordRestaurantAudit $audit) {}

    public function __invoke(
        Restaurant $restaurant,
        User $actor,
        int $orderId,
        int $lineId,
        RestaurantOrderStatus $target,
        ?int $quantity = null,
    ): void {
        DB::transaction(function () use ($restaurant, $actor, $orderId, $lineId, $target, $quantity): void {
            $lockedRestaurant = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
            abort_unless($lockedRestaurant->serviceFeatureEnabled('kitchen_display'), 404);
            $role = $actor->restaurantRole($lockedRestaurant);
            abort_unless($role?->canManageOrderStatuses(), 403);
            if ($target === RestaurantOrderStatus::Served) {
                abort_unless($role?->canServeOrderItems(), 403);
            }

            $order = RestaurantOrder::query()->where('restaurant_id', $lockedRestaurant->id)
                ->lockForUpdate()->findOrFail($orderId);
            $line = RestaurantOrderLine::query()->where('restaurant_id', $lockedRestaurant->id)
                ->where('restaurant_order_id', $order->id)->lockForUpdate()->findOrFail($lineId);
            $from = match ($target) {
                RestaurantOrderStatus::Preparing => RestaurantOrderStatus::Submitted,
                RestaurantOrderStatus::Ready => RestaurantOrderStatus::Preparing,
                RestaurantOrderStatus::Served => RestaurantOrderStatus::Ready,
                RestaurantOrderStatus::Submitted => null,
            };
            abort_if($from === null, 422, 'Choose the next available order status.');
            $fromColumn = $from->value.'_quantity';
            $toColumn = $target->value.'_quantity';
            $availableQuantity = (int) $line->{$fromColumn};
            $movedQuantity = $quantity ?? $availableQuantity;
            abort_if($movedQuantity < 1 || $movedQuantity > $availableQuantity, 422, 'Choose a quantity available in the previous order status.');

            $changedAt = now();
            $progress = [
                'submitted' => (int) $line->submitted_quantity,
                'preparing' => (int) $line->preparing_quantity,
                'ready' => (int) $line->ready_quantity,
                'served' => (int) $line->served_quantity,
            ];
            $progress[$from->value] -= $movedQuantity;
            $progress[$target->value] += $movedQuantity;
            $line->forceFill([
                $fromColumn => $progress[$from->value],
                $toColumn => $progress[$target->value],
                'status' => $this->lineStatus(
                    $progress['submitted'],
                    $progress['preparing'],
                    $progress['ready'],
                    $progress['served'],
                )->value,
                'status_updated_at' => $changedAt,
            ])->save();
            DB::table('restaurant_order_status_events')->insert([
                'restaurant_id' => $lockedRestaurant->id,
                'restaurant_order_id' => $order->id,
                'restaurant_order_line_id' => $line->id,
                'changed_by' => $actor->id,
                'from_status' => $from->value,
                'to_status' => $target->value,
                'quantity' => $movedQuantity,
                'changed_at' => $changedAt,
            ]);

            $orderLines = RestaurantOrderLine::query()->where('restaurant_id', $lockedRestaurant->id)
                ->where('restaurant_order_id', $order->id)->get();
            $aggregate = $this->orderStatus($orderLines->all());
            $order->forceFill(['status' => $aggregate->value, 'status_updated_at' => $changedAt])->save();

            ($this->audit)($lockedRestaurant, $actor, 'order.line_status_changed', [
                'order_id' => $order->id,
                'line_id' => $line->id,
                'from_status' => $from->value,
                'to_status' => $target->value,
                'quantity' => $movedQuantity,
            ]);
        }, attempts: 3);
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

    /** @param list<RestaurantOrderLine> $lines */
    private function orderStatus(array $lines): RestaurantOrderStatus
    {
        if ($lines !== [] && collect($lines)->every(fn (RestaurantOrderLine $line): bool => (int) $line->served_quantity === (int) $line->quantity)) {
            return RestaurantOrderStatus::Served;
        }

        if ($lines !== [] && collect($lines)->every(fn (RestaurantOrderLine $line): bool => (int) $line->ready_quantity + (int) $line->served_quantity === (int) $line->quantity)) {
            return RestaurantOrderStatus::Ready;
        }

        foreach ($lines as $line) {
            if ((int) $line->preparing_quantity + (int) $line->ready_quantity + (int) $line->served_quantity > 0) {
                return RestaurantOrderStatus::Preparing;
            }
        }

        return RestaurantOrderStatus::Submitted;
    }
}
