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

    public function __invoke(Restaurant $restaurant, User $actor, int $orderId, int $lineId, RestaurantOrderStatus $target): void
    {
        DB::transaction(function () use ($restaurant, $actor, $orderId, $lineId, $target): void {
            $lockedRestaurant = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
            abort_unless($lockedRestaurant->serviceFeatureEnabled('kitchen_display'), 404);
            $role = $actor->restaurantRole($lockedRestaurant);
            abort_unless($role?->canManageOrderStatuses(), 403);

            $order = RestaurantOrder::query()->where('restaurant_id', $lockedRestaurant->id)
                ->lockForUpdate()->findOrFail($orderId);
            abort_unless(in_array($order->payment_status, ['not_required', 'paid'], true), 409, 'Confirm payment before sending this order to the kitchen.');
            $line = RestaurantOrderLine::query()->where('restaurant_id', $lockedRestaurant->id)
                ->where('restaurant_order_id', $order->id)->lockForUpdate()->findOrFail($lineId);
            $current = RestaurantOrderStatus::tryFrom($line->status);
            abort_if($current === null || $current->next() !== $target, 422, 'Choose the next available order status.');
            $changedAt = now();
            $line->forceFill(['status' => $target->value, 'status_updated_at' => $changedAt])->save();
            DB::table('restaurant_order_status_events')->insert([
                'restaurant_id' => $lockedRestaurant->id,
                'restaurant_order_id' => $order->id,
                'restaurant_order_line_id' => $line->id,
                'changed_by' => $actor->id,
                'from_status' => $current->value,
                'to_status' => $target->value,
                'changed_at' => $changedAt,
            ]);

            $lineStatuses = RestaurantOrderLine::query()->where('restaurant_order_id', $order->id)->pluck('status');
            $aggregate = $lineStatuses->every(fn (string $status): bool => $status === RestaurantOrderStatus::Served->value)
                ? RestaurantOrderStatus::Served
                : ($lineStatuses->every(fn (string $status): bool => in_array($status, [RestaurantOrderStatus::Ready->value, RestaurantOrderStatus::Served->value], true))
                    ? RestaurantOrderStatus::Ready
                    : ($lineStatuses->contains(fn (string $status): bool => in_array($status, [
                        RestaurantOrderStatus::Preparing->value,
                        RestaurantOrderStatus::Ready->value,
                        RestaurantOrderStatus::Served->value,
                    ], true))
                        ? RestaurantOrderStatus::Preparing
                        : RestaurantOrderStatus::Submitted));
            $order->forceFill(['status' => $aggregate->value, 'status_updated_at' => $changedAt])->save();

            ($this->audit)($lockedRestaurant, $actor, 'order.line_status_changed', [
                'order_id' => $order->id,
                'line_id' => $line->id,
                'from_status' => $current->value,
                'to_status' => $target->value,
            ]);
        }, attempts: 3);
    }
}
