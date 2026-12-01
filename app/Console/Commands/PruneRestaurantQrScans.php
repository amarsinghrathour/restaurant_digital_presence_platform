<?php

namespace App\Console\Commands;

use App\Domain\Restaurants\QrScanReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneRestaurantQrScans extends Command
{
    protected $signature = 'qr:prune-scans';

    protected $description = 'Remove expired QR scan records in bounded batches';

    public function handle(): int
    {
        $cutoff = now('UTC')->subDays(QrScanReport::RETENTION_DAYS);
        $expired = DB::table('restaurant_qr_scans')->where('scanned_at', '<', $cutoff);
        $deleted = 0;

        for ($batch = 0; $batch < 20; $batch++) {
            $ids = (clone $expired)->orderBy('scanned_at')->orderBy('id')->limit(1000)->pluck('id');
            if ($ids->isEmpty()) {
                break;
            }

            $deleted += (clone $expired)->whereIn('id', $ids)->delete();
        }

        $backlog = (clone $expired)->count();
        $this->info("Removed {$deleted} expired QR scans.");
        if ($backlog > 0) {
            $this->warn("{$backlog} expired QR scans remain for the next scheduled run.");
        }

        return self::SUCCESS;
    }
}
