<?php

namespace App\Http\Controllers;

use App\Domain\WhatsApp\RespondToWhatsAppGuest;
use App\Models\RestaurantWhatsAppConnection;
use App\Models\RestaurantWhatsAppConsent;
use App\Models\RestaurantWhatsAppMessage;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\JsonResponse;

class MetaWhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub_mode');
        $token = (string) $request->query('hub_verify_token', '');
        $challenge = (string) $request->query('hub_challenge', '');
        $expected = (string) config('services.whatsapp.verify_token', '');

        abort_unless(
            $mode === 'subscribe'
            && $expected !== ''
            && $challenge !== ''
            && hash_equals($expected, $token),
            403,
        );

        return response($challenge, 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request): JsonResponse
    {
        $body = $request->getContent();
        $secret = (string) config('services.whatsapp.app_secret', '');
        $signature = (string) $request->header('X-Hub-Signature-256', '');

        abort_if(strlen($body) > 1_048_576, 413);
        abort_unless($secret !== '' && preg_match('/\Asha256=[a-f0-9]{64}\z/i', $signature) === 1, 401);
        abort_unless(hash_equals('sha256='.hash_hmac('sha256', $body, $secret), strtolower($signature)), 401);

        $payload = json_decode($body, true);
        abort_unless(is_array($payload) && ($payload['object'] ?? null) === 'whatsapp_business_account', 400);

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? null) !== 'messages' || ! is_array($change['value'] ?? null)) {
                    continue;
                }

                $value = $change['value'];
                $phoneNumberId = (string) ($value['metadata']['phone_number_id'] ?? '');
                if ($phoneNumberId === '') {
                    continue;
                }

                $connection = RestaurantWhatsAppConnection::query()
                    ->where('phone_number_id', $phoneNumberId)
                    ->where('status', 'connected')
                    ->first();
                if ($connection === null) {
                    continue;
                }

                foreach ($value['messages'] ?? [] as $message) {
                    $this->recordInboundMessage($connection, $message);
                }
                foreach ($value['statuses'] ?? [] as $status) {
                    $this->updateOutboundStatus($status);
                }
            }
        }

        return response()->json(['received' => true]);
    }

    /** @param array<string, mixed> $message */
    private function recordInboundMessage(RestaurantWhatsAppConnection $connection, array $message): void
    {
        $providerId = (string) ($message['id'] ?? '');
        $recipient = preg_replace('/\D+/', '', (string) ($message['from'] ?? ''));
        if ($providerId === '' || $recipient === '' || strlen($providerId) > 128) {
            return;
        }
        $recipient = '+'.$recipient;

        try {
            $stored = RestaurantWhatsAppMessage::query()->create([
                'restaurant_id' => $connection->restaurant_id,
                'recipient' => $recipient,
                'purpose' => 'inbound',
                'event_key' => 'inbound:'.substr($providerId, 0, 108),
                'template_name' => 'inbound',
                'provider_message_id' => $providerId,
                'status' => 'received',
            ]);
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                return;
            }
            throw $exception;
        }

        $body = strtolower(trim((string) data_get($message, 'text.body', '')));
        if (in_array($body, ['stop', 'unsubscribe', 'cancel', 'end', 'quit'], true)) {
            DB::transaction(function () use ($connection, $recipient, $stored): void {
                RestaurantWhatsAppConsent::query()->create([
                    'restaurant_id' => $connection->restaurant_id,
                    'phone_number' => $recipient,
                    'purpose' => 'order_updates',
                    'action' => 'withdrawn',
                    'notice_version' => 'whatsapp-stop-v1',
                    'source' => 'whatsapp',
                    'occurred_at' => now(),
                ]);

                RestaurantWhatsAppMessage::query()
                    ->where('restaurant_id', $connection->restaurant_id)
                    ->where('recipient', $recipient)
                    ->where('purpose', 'order_updates')
                    ->whereIn('status', ['pending', 'processing'])
                    ->update(['status' => 'suppressed', 'updated_at' => now()]);

                $stored->forceFill(['status' => 'opt_out'])->save();
            });
        }

        app(RespondToWhatsAppGuest::class)->handle($connection, $message);
    }

    /** @param array<string, mixed> $status */
    private function updateOutboundStatus(array $status): void
    {
        $providerId = (string) ($status['id'] ?? '');
        $newStatus = (string) ($status['status'] ?? '');
        $states = ['pending' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];
        if ($providerId === '' || ! in_array($newStatus, ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }

        $message = RestaurantWhatsAppMessage::query()->where('provider_message_id', $providerId)->first();
        if ($message === null) {
            return;
        }

        if ($newStatus === 'failed') {
            $message->forceFill([
                'status' => 'failed',
                'last_error_code' => substr((string) data_get($status, 'errors.0.code', 'provider_failed'), 0, 80),
            ])->save();

            return;
        }

        if (($states[$newStatus] ?? 0) > ($states[$message->status] ?? 0)) {
            $message->forceFill(['status' => $newStatus])->save();
        }
    }
}
