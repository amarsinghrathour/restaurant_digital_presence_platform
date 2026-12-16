<?php

namespace App\Observers;

use App\Models\Restaurant;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderLine;
use App\Models\RestaurantWhatsAppMessage;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Database\Eloquent\Model;

class RestaurantOrderWhatsAppObserver implements ShouldHandleEventsAfterCommit
{
    public function created(Model $model): void
    {
        if (! $model instanceof RestaurantOrder) {
            return;
        }

        $order = $model;
        $this->enqueue($order, 'order_accepted', [
            'restaurant' => $order->restaurant_name,
            'order_number' => $order->display_number ?: $order->order_number,
        ]);
    }

    public function updated(Model $model): void
    {
        if ($model instanceof RestaurantOrder) {
            if ($model->wasChanged('bill_requested_at') && $model->bill_requested_at !== null) {
                $this->enqueue($model, 'bill_ready', [
                    'restaurant' => $model->restaurant_name,
                    'order_number' => $model->display_number ?: $model->order_number,
                ]);
            }
            if ($model->wasChanged('payment_status') && $model->payment_status === 'paid') {
                $this->enqueue($model, 'payment_confirmed', [
                    'restaurant' => $model->restaurant_name,
                    'order_number' => $model->display_number ?: $model->order_number,
                ]);
            }

            return;
        }
        if (! $model instanceof RestaurantOrderLine) {
            return;
        }

        $line = $model;
        if (! $line->wasChanged(['ready_quantity', 'served_quantity'])) {
            return;
        }

        $order = $line->order()->first();
        if (! $order instanceof RestaurantOrder) {
            return;
        }

        $readyQuantity = (int) $line->ready_quantity;
        if ($readyQuantity > 0) {
            $this->enqueue($order, 'line_ready_'.$line->getKey().'_'.$readyQuantity, [
                'restaurant' => $order->restaurant_name,
                'order_number' => $order->display_number ?: $order->order_number,
                'item_name' => $line->item_name,
                'ready_quantity' => (string) $readyQuantity,
            ]);
        }
    }

    /** @param array<string, string> $parameters */
    private function enqueue(RestaurantOrder $order, string $eventKey, array $parameters): void
    {
        $restaurant = $order->restaurant;
        if (
            ! $restaurant instanceof Restaurant
            || ! $order->whatsapp_order_updates_opt_in
            || ! is_string($order->customer_phone_e164)
            || ! $restaurant->serviceFeatureEnabled('whatsapp_automation')
        ) {
            return;
        }

        $connection = $restaurant->whatsAppConnection;
        if (! $connection || $connection->status !== 'connected' || ! filled($connection->phone_number_id)) {
            return;
        }

        $latestConsent = $restaurant->whatsAppConsents()
            ->where('phone_number', $order->customer_phone_e164)
            ->where('purpose', 'order_updates')
            ->latest('occurred_at')
            ->first();

        if ($latestConsent?->action !== 'granted') {
            return;
        }

        RestaurantWhatsAppMessage::query()->firstOrCreate([
            'restaurant_id' => $restaurant->id,
            'event_key' => $eventKey,
            'recipient' => $order->customer_phone_e164,
        ], [
            'restaurant_order_id' => $order->id,
            'purpose' => 'order_updates',
            'template_name' => match (true) {
                $eventKey === 'order_accepted' => (string) config('services.whatsapp.order_accepted_template', 'tableleaf_order_accepted'),
                $eventKey === 'bill_ready' => (string) config('services.whatsapp.bill_ready_template', 'tableleaf_bill_ready'),
                $eventKey === 'payment_confirmed' => (string) config('services.whatsapp.payment_confirmed_template', 'tableleaf_payment_confirmed'),
                default => (string) config('services.whatsapp.item_ready_template', 'tableleaf_item_ready'),
            },
            'template_parameters' => $parameters,
            'status' => 'pending',
            'next_attempt_at' => now(),
        ]);
    }
}
