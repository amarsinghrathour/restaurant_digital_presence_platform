<?php

namespace App\Domain\Orders;

use App\Models\Restaurant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AllocateRestaurantOrderDisplayNumber
{
    public function __invoke(Restaurant $restaurant, ?CarbonInterface $placedAt = null): string
    {
        $date = $placedAt === null
            ? CarbonImmutable::now('Asia/Kolkata')
            : CarbonImmutable::instance($placedAt)->setTimezone('Asia/Kolkata');
        $financialYearStart = $date->month >= 4 ? $date->year : $date->year - 1;
        $financialYear = sprintf('%02d-%02d', $financialYearStart % 100, ($financialYearStart + 1) % 100);
        $now = now();

        return DB::transaction(function () use ($restaurant, $financialYearStart, $financialYear, $now): string {
            $prefix = self::prefixFromRestaurantName($restaurant->name);
            DB::table('restaurant_order_number_counters')->insertOrIgnore([
                'restaurant_id' => $restaurant->id,
                'financial_year_start' => $financialYearStart,
                'prefix' => $prefix,
                'last_sequence' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $counter = DB::table('restaurant_order_number_counters')
                ->where('restaurant_id', $restaurant->id)
                ->where('financial_year_start', $financialYearStart)
                ->lockForUpdate()
                ->first();

            $sequence = (int) $counter->last_sequence + 1;
            DB::table('restaurant_order_number_counters')
                ->where('id', $counter->id)
                ->update(['last_sequence' => $sequence, 'updated_at' => $now]);

            return sprintf('%s-%s-%06d', $counter->prefix, $financialYear, $sequence);
        }, attempts: 3);
    }

    public static function prefixFromRestaurantName(string $restaurantName): string
    {
        $normalizedName = Str::upper(Str::ascii($restaurantName));
        $words = preg_split('/[^A-Z0-9]+/', $normalizedName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return 'RES';
        }

        if (count($words) === 1) {
            return Str::substr($words[0], 0, 3);
        }

        return collect($words)->take(3)->map(fn (string $word): string => Str::substr($word, 0, 1))->implode('');
    }
}
