<?php

namespace App\Domain\WhatsApp;

use App\Models\RestaurantWhatsAppMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class DispatchRestaurantWhatsAppOutbox
{
    private const MAX_ATTEMPTS = 5;

    public function handle(int $limit = 50): int
    {
        $messageIds = RestaurantWhatsAppMessage::query()
            ->where(function (Builder $query): void {
                $query->where(function (Builder $pending): void {
                    $pending->where('status', 'pending')
                        ->where(fn (Builder $due) => $due->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()));
                })->orWhere(function (Builder $stale): void {
                    $stale->where('status', 'processing')->where('updated_at', '<=', now()->subMinutes(10));
                });
            })
            ->orderBy('id')
            ->limit(max(1, min($limit, 200)))
            ->pluck('id');

        $processed = 0;
        foreach ($messageIds as $messageId) {
            if ($this->deliver((int) $messageId)) {
                $processed++;
            }
        }

        return $processed;
    }

    private function deliver(int $messageId): bool
    {
        $message = DB::transaction(function () use ($messageId): ?RestaurantWhatsAppMessage {
            $lockedMessage = RestaurantWhatsAppMessage::query()->lockForUpdate()->find($messageId);
            if ($lockedMessage === null || ! in_array($lockedMessage->status, ['pending', 'processing'], true)) {
                return null;
            }
            if ($lockedMessage->status === 'processing' && $lockedMessage->updated_at?->gt(now()->subMinutes(10))) {
                return null;
            }

            $order = $lockedMessage->restaurant_order_id === null ? null : $lockedMessage->order()->first();
            $restaurant = $lockedMessage->restaurant()->first();
            $connection = $restaurant?->whatsAppConnection()->first();
            $latestConsent = $restaurant?->whatsAppConsents()
                ->where('phone_number', $lockedMessage->recipient)
                ->where('purpose', $lockedMessage->purpose)
                ->latest('occurred_at')->first();

            if (
                $restaurant === null
                || $order === null
                || $order->restaurant_id !== $restaurant->id
                || ! $order->whatsapp_order_updates_opt_in
                || $order->customer_phone_e164 !== $lockedMessage->recipient
                || $latestConsent?->action !== 'granted'
                || ! $restaurant->serviceFeatureEnabled('whatsapp_automation')
                || $connection === null
                || $connection->status !== 'connected'
                || ! filled($connection->phone_number_id)
                || ! filled($connection->access_token)
            ) {
                $lockedMessage->forceFill(['status' => 'suppressed', 'last_error_code' => 'not_eligible'])->save();

                return null;
            }

            if ($lockedMessage->attempts >= self::MAX_ATTEMPTS) {
                $lockedMessage->forceFill(['status' => 'failed', 'last_error_code' => 'attempt_limit'])->save();

                return null;
            }

            $lockedMessage->forceFill([
                'status' => 'processing',
                'attempts' => $lockedMessage->attempts + 1,
                'last_error_code' => null,
            ])->save();

            return $lockedMessage->load(['restaurant.whatsAppConnection', 'order']);
        }, attempts: 3);

        if (! $message instanceof RestaurantWhatsAppMessage) {
            return false;
        }

        try {
            $response = Http::withToken($message->restaurant->whatsAppConnection->access_token)
                ->acceptJson()
                ->asJson()
                ->timeout(12)
                ->post(sprintf(
                    'https://graph.facebook.com/%s/%s/messages',
                    config('services.whatsapp.api_version', 'v27.0'),
                    $message->restaurant->whatsAppConnection->phone_number_id,
                ), $this->payload($message));
        } catch (ConnectionException) {
            $this->retry($message, 'network_error');

            return true;
        } catch (Throwable) {
            $this->fail($message, 'transport_error');

            return true;
        }

        if ($response->successful()) {
            $providerMessageId = data_get($response->json(), 'messages.0.id');
            $message->forceFill([
                'status' => 'sent',
                'provider_message_id' => is_string($providerMessageId) ? $providerMessageId : null,
                'sent_at' => now(),
                'next_attempt_at' => null,
                'last_error_code' => null,
            ])->save();

            return true;
        }

        $errorCode = (string) (data_get($response->json(), 'error.code') ?? 'http_'.$response->status());
        if ($response->status() === 429 || $response->serverError()) {
            $this->retry($message, $errorCode);
        } else {
            $this->fail($message, $errorCode);
        }

        return true;
    }

    /** @return array<string, mixed> */
    private function payload(RestaurantWhatsAppMessage $message): array
    {
        $parameters = [];
        foreach ($message->template_parameters ?? [] as $value) {
            $parameters[] = ['type' => 'text', 'text' => (string) $value];
        }

        return [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $message->recipient,
            'type' => 'template',
            'template' => [
                'name' => $message->template_name,
                'language' => ['code' => config('services.whatsapp.template_locale', 'en')],
                'components' => [[
                    'type' => 'body',
                    'parameters' => $parameters,
                ]],
            ],
        ];
    }

    private function retry(RestaurantWhatsAppMessage $message, string $errorCode): void
    {
        if ($message->attempts >= self::MAX_ATTEMPTS) {
            $this->fail($message, $errorCode);

            return;
        }

        $delaySeconds = min(3600, 30 * (2 ** max(0, $message->attempts - 1)));
        $message->forceFill([
            'status' => 'pending',
            'next_attempt_at' => now()->addSeconds($delaySeconds),
            'last_error_code' => $this->redactedErrorCode($errorCode),
        ])->save();
    }

    private function fail(RestaurantWhatsAppMessage $message, string $errorCode): void
    {
        $message->forceFill([
            'status' => 'failed',
            'next_attempt_at' => null,
            'last_error_code' => $this->redactedErrorCode($errorCode),
        ])->save();
    }

    private function redactedErrorCode(string $errorCode): string
    {
        return substr((string) preg_replace('/[^A-Za-z0-9_.-]/', '_', $errorCode), 0, 80);
    }
}
