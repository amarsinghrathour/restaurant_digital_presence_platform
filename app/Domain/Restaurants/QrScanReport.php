<?php

namespace App\Domain\Restaurants;

use App\Domain\Availability\MenuAvailability;
use App\Models\Restaurant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class QrScanReport
{
    public const RETENTION_DAYS = 90;

    /**
     * @return array{start: string, end: string, periods: Collection, destinations: Collection, devices: Collection, referrers: Collection}
     */
    public function summarize(
        Restaurant $restaurant,
        int $days,
        string $grouping,
        ?string $code,
        ?string $destination,
    ): array {
        $today = now($restaurant->timezone ?? MenuAvailability::DEFAULT_TIMEZONE);
        $start = $today->copy()->subDays($days - 1)->toDateString();
        $end = $today->toDateString();

        $scans = DB::table('restaurant_qr_scans')->where('restaurant_id', $restaurant->id)
            ->whereBetween('scan_date', [$start, $end]);
        if ($code === 'legacy') {
            $scans->where('qr_type', 'legacy');
        } elseif ($code !== null) {
            $scans->where('qr_code_id', (int) $code);
        }
        if ($destination !== null) {
            $scans->where('destination', $destination);
        }

        $daily = (clone $scans)->selectRaw('scan_date, COUNT(*) AS total_scans, COUNT(DISTINCT visitor_key) AS daily_visitors')
            ->groupBy('scan_date');
        $periods = $grouping === 'month'
            ? DB::query()->fromSub($daily, 'daily_scans')
                ->selectRaw('SUBSTR(scan_date, 1, 7) AS period, SUM(total_scans) AS total_scans, SUM(daily_visitors) AS daily_visitors')
                ->groupByRaw('SUBSTR(scan_date, 1, 7)')->orderByDesc('period')->get()
            : $daily->addSelect('scan_date as period')->orderByDesc('scan_date')->get();

        $destinations = (clone $scans)->selectRaw('destination, COUNT(*) AS total_scans')->groupBy('destination')
            ->orderByDesc('total_scans')->orderBy('destination')->get();
        $devices = (clone $scans)->selectRaw('device, COUNT(*) AS total_scans')->groupBy('device')
            ->orderByDesc('total_scans')->orderBy('device')->get();

        $referrers = $scans->whereNotNull('referrer_host')->selectRaw('referrer_host, COUNT(*) AS total_scans')
            ->groupBy('referrer_host')->orderByDesc('total_scans')->orderBy('referrer_host')->limit(12)->get();

        return compact('start', 'end', 'periods', 'destinations', 'devices', 'referrers');
    }
}
