<?php

namespace App\Domain\Restaurants;

use App\Domain\Availability\MenuAvailability;
use App\Models\Restaurant;
use App\Models\RestaurantQrCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RecordQrScan
{
    public function __invoke(Request $request, Restaurant $restaurant, ?RestaurantQrCode $code): void
    {
        if (! $request->isMethod('GET')) {
            return;
        }

        $now = now('UTC');
        $date = $now->copy()->setTimezone($restaurant->timezone ?? MenuAvailability::DEFAULT_TIMEZONE)->toDateString();

        DB::table('restaurant_qr_scans')->insert([
            'restaurant_id' => $restaurant->id,
            'qr_code_id' => $code?->id,
            'qr_type' => $code === null ? 'legacy' : 'managed',
            'destination' => $code?->destination->value,
            'scanned_at' => $now,
            'scan_date' => $date,
            'visitor_key' => $this->visitorKey($request, $restaurant, $date),
            'device' => $this->device($request->userAgent()),
            'referrer_host' => $this->referrerHost($request->headers->get('referer')),
        ]);
    }

    private function visitorKey(Request $request, Restaurant $restaurant, string $date): ?string
    {
        $appKey = (string) config('app.key');
        if ($appKey === '' || ! $request->hasSession() || $request->session()->getId() === '') {
            return null;
        }

        return hash_hmac('sha256', 'qr-visit-v1|'.$restaurant->id.'|'.$date.'|'.$request->session()->getId(), $appKey);
    }

    private function referrerHost(?string $url): ?string
    {
        if ($url === null || strlen($url) > 4096) {
            return null;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($scheme) || ! in_array(strtolower($scheme), ['http', 'https'], true) || ! is_string($host)) {
            return null;
        }

        $host = strtolower(rtrim($host, '.'));
        if (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            || preg_match('/\.[a-z][a-z0-9-]*$/D', $host) !== 1
            || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        return $host;
    }

    private function device(?string $userAgent): string
    {
        $agent = strtolower(substr($userAgent ?? '', 0, 512));

        return match (true) {
            preg_match('/ipad|tablet|kindle|silk|playbook/', $agent) === 1,
            str_contains($agent, 'android') && ! str_contains($agent, 'mobile') => 'tablet',
            preg_match('/mobile|iphone|ipod|windows phone/', $agent) === 1 => 'mobile',
            preg_match('/windows|macintosh|x11|chromeos|cros|linux/', $agent) === 1 => 'desktop',
            default => 'unknown',
        };
    }
}
