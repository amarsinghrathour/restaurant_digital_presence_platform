<?php

namespace App\Domain\WhatsApp;

use App\Models\Restaurant;
use App\Models\RestaurantDomain;
use App\Models\RestaurantOrder;
use App\Models\RestaurantSiteProfile;
use App\Models\RestaurantWhatsAppConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RespondToWhatsAppGuest
{
    /** @param array<string, mixed> $message */
    public function handle(RestaurantWhatsAppConnection $connection, array $message): void
    {
        $timestamp = filter_var($message['timestamp'] ?? null, FILTER_VALIDATE_INT);
        if ($timestamp === false || $timestamp < now()->subHours(24)->timestamp || $timestamp > now()->addMinutes(5)->timestamp) {
            return;
        }

        $phone = '+'.preg_replace('/\D+/', '', (string) ($message['from'] ?? ''));
        $text = trim((string) data_get($message, 'text.body', ''));
        if ($phone === '+' || $text === '') {
            return;
        }

        $restaurant = Restaurant::query()->find($connection->restaurant_id);
        if ($restaurant === null || ! $restaurant->serviceFeatureEnabled('whatsapp_automation')) {
            return;
        }

        $reply = $this->reply($restaurant, $phone, $text);
        if ($reply === null) {
            return;
        }

        try {
            $response = Http::withToken((string) $connection->access_token)
                ->acceptJson()->asJson()->timeout(8)
                ->post(sprintf('https://graph.facebook.com/%s/%s/messages', config('services.whatsapp.api_version'), $connection->phone_number_id), [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $phone,
                    'type' => 'text',
                    'text' => ['preview_url' => false, 'body' => mb_substr($reply, 0, 900)],
                ]);
            if (! $response->successful()) {
                Log::warning('WhatsApp guest reply failed.', ['status' => $response->status(), 'error_code' => data_get($response->json(), 'error.code')]);
            }
        } catch (\Throwable $exception) {
            Log::warning('WhatsApp guest reply transport failed.', ['exception_type' => $exception::class]);
        }
    }

    private function reply(Restaurant $restaurant, string $phone, string $text): ?string
    {
        $normalized = mb_strtolower(trim($text));
        if (in_array($normalized, ['menu', 'hi', 'hello', 'help'], true)) {
            $verifiedDomain = RestaurantDomain::query()
                ->where('restaurant_id', $restaurant->id)
                ->whereNotNull('verified_at')
                ->whereNotNull('tls_verified_at')
                ->first();
            $menuUrl = $verifiedDomain !== null
                ? 'https://'.$verifiedDomain->domain.'/menu'
                : route('menu.show', $restaurant->slug);

            return $restaurant->name.' menu: '.$menuUrl."\nReply HOURS, STATUS <order number>, or WAITER <order number>.".$this->contactFallback($restaurant);
        }

        if (in_array($normalized, ['hours', 'timings', 'opening hours'], true)) {
            return $this->openingHours($restaurant);
        }

        if (preg_match('/\Astatus\s+([a-z0-9-]{4,40})\z/i', $text, $matches) === 1) {
            return $this->orderStatus($restaurant, $phone, strtoupper($matches[1]));
        }

        if (preg_match('/\Awaiter\s+([a-z0-9-]{4,40})\z/i', $text, $matches) === 1) {
            return $this->requestWaiter($restaurant, $phone, strtoupper($matches[1]), $text);
        }

        if (preg_match('/\A(?:stop|unsubscribe|cancel|end|quit)\z/i', $text) === 1) {
            return 'You are opted out of WhatsApp order updates from '.$restaurant->name.'. You can still contact the restaurant directly.';
        }

        return 'I can help with menu, hours, order status or a waiter. Reply MENU, HOURS, STATUS <order number>, or WAITER <order number>.'.$this->contactFallback($restaurant);
    }

    private function openingHours(Restaurant $restaurant): string
    {
        $profile = RestaurantSiteProfile::query()->where('restaurant_id', $restaurant->id)->first();
        $hours = $profile?->opening_hours ?? [];
        if ($hours === []) {
            return 'Opening hours are not available here. Please check the restaurant website or contact the staff.'.$this->contactFallback($restaurant);
        }

        $lines = [];
        foreach (RestaurantSiteProfile::DAYS as $day) {
            $entry = $hours[$day] ?? null;
            $label = ucfirst($day);
            if (! is_array($entry) || ($entry['closed'] ?? false)) {
                $lines[] = $label.': Closed';

                continue;
            }
            $opens = trim((string) ($entry['opens'] ?? ''));
            $closes = trim((string) ($entry['closes'] ?? ''));
            $lines[] = $label.': '.($opens !== '' && $closes !== '' ? $opens.'–'.$closes : 'Hours unavailable');
        }

        return $restaurant->name." opening hours:\n".implode("\n", $lines);
    }

    private function orderStatus(Restaurant $restaurant, string $phone, string $orderNumber): string
    {
        $order = RestaurantOrder::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('customer_phone_e164', $phone)
            ->whereRaw('UPPER(display_number) = ?', [$orderNumber])
            ->with('lines')
            ->first();
        if ($order === null) {
            return 'We could not find that order for this WhatsApp number. Check the number and try again, or ask a waiter.';
        }

        $counts = ['preparing_quantity' => 0, 'ready_quantity' => 0, 'served_quantity' => 0, 'submitted_quantity' => 0];
        foreach ($order->lines as $line) {
            foreach (array_keys($counts) as $field) {
                $counts[$field] += (int) $line->{$field};
            }
        }

        return "Order {$order->display_number}: {$counts['submitted_quantity']} waiting, {$counts['preparing_quantity']} preparing, {$counts['ready_quantity']} ready, {$counts['served_quantity']} served.";
    }

    private function requestWaiter(Restaurant $restaurant, string $phone, string $orderNumber, string $message): string
    {
        $order = RestaurantOrder::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('customer_phone_e164', $phone)
            ->whereRaw('UPPER(display_number) = ?', [$orderNumber])
            ->first();
        if ($order === null) {
            return 'We could not match that order to this WhatsApp number. Please ask a waiter in person.';
        }

        DB::table('restaurant_whatsapp_handoffs')->insertOrIgnore([
            'restaurant_id' => $restaurant->id,
            'restaurant_order_id' => $order->id,
            'phone_number' => $phone,
            'message' => mb_substr($message, 0, 500),
            'status' => 'open',
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return 'Your waiter request for order '.$order->display_number.' is visible to restaurant staff. If no one arrives shortly, please ask staff in person.';
    }

    private function contactFallback(Restaurant $restaurant): string
    {
        $phone = RestaurantSiteProfile::query()->where('restaurant_id', $restaurant->id)->value('phone');

        return is_string($phone) && $phone !== ''
            ? "\nFor direct help, call {$phone}."
            : "\nFor direct help, please ask restaurant staff in person.";
    }
}
