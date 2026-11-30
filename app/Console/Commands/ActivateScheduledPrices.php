<?php

namespace App\Console\Commands;

use App\Domain\Pricing\UpdateRestaurantPrices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ActivateScheduledPrices extends Command
{
    protected $signature = 'pricing:activate-scheduled';

    protected $description = 'Apply due restaurant prices and record their history';

    public function handle(UpdateRestaurantPrices $pricing): int
    {
        $asOf = now();
        $activated = 0;
        foreach (DB::table('menu_scheduled_prices')->where('status', 'pending')
            ->where('effective_at', '<=', $asOf)->select('id', 'restaurant_id', 'menu_item_id')->lazyById(100) as $schedule) {
            $activated += $pricing->activateDueForItem($schedule->restaurant_id, $schedule->menu_item_id, $asOf);
        }

        $this->info("Activated {$activated} scheduled prices.");

        return self::SUCCESS;
    }
}
