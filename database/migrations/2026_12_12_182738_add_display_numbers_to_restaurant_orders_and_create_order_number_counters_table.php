<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('restaurant_order_number_counters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('financial_year_start');
            $table->string('prefix', 3);
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->timestamps();
            $table->unique(['restaurant_id', 'financial_year_start'], 'order_number_counters_tenant_year_uq');
        });

        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->string('display_number', 32)->nullable()->after('order_number');
        });

        $counters = [];
        $updates = [];
        DB::table('restaurant_orders as orders')
            ->join('restaurants', 'restaurants.id', '=', 'orders.restaurant_id')
            ->select([
                'orders.id',
                'orders.restaurant_id',
                'restaurants.name as restaurant_name',
                'orders.placed_at',
                'orders.created_at',
            ])
            ->whereNull('orders.display_number')
            ->orderBy('orders.restaurant_id')
            ->orderBy('orders.placed_at')
            ->orderBy('orders.id')
            ->cursor()
            ->each(function (object $order) use (&$counters, &$updates): void {
                $financialYearStart = $this->financialYearStart($order->placed_at ?? $order->created_at);
                $counterKey = $order->restaurant_id.'-'.$financialYearStart;
                if (! isset($counters[$counterKey])) {
                    $counters[$counterKey] = [
                        'restaurant_id' => $order->restaurant_id,
                        'financial_year_start' => $financialYearStart,
                        'prefix' => $this->prefixFromRestaurantName($order->restaurant_name),
                        'last_sequence' => 0,
                    ];
                }

                $counters[$counterKey]['last_sequence']++;
                $yearLabel = sprintf('%02d-%02d', $financialYearStart % 100, ($financialYearStart + 1) % 100);
                $displayNumber = sprintf(
                    '%s-%s-%06d',
                    $counters[$counterKey]['prefix'],
                    $yearLabel,
                    $counters[$counterKey]['last_sequence'],
                );
                $updates[] = ['id' => $order->id, 'display_number' => $displayNumber];

                if (count($updates) >= 500) {
                    $this->updateDisplayNumbers($updates);
                    $updates = [];
                }
            });

        if ($updates !== []) {
            $this->updateDisplayNumbers($updates);
        }

        foreach ($counters as $counter) {
            DB::table('restaurant_order_number_counters')->insert([
                ...$counter,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->unique(['restaurant_id', 'display_number'], 'orders_tenant_display_number_uq');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropUnique('orders_tenant_display_number_uq');
            $table->dropColumn('display_number');
        });

        Schema::dropIfExists('restaurant_order_number_counters');
    }

    private function financialYearStart(?string $date): int
    {
        $placedAt = CarbonImmutable::parse($date ?? now(), config('app.timezone', 'UTC'))->setTimezone('Asia/Kolkata');

        return $placedAt->month >= 4 ? $placedAt->year : $placedAt->year - 1;
    }

    private function prefixFromRestaurantName(string $restaurantName): string
    {
        $words = preg_split('/[^A-Z0-9]+/', Str::upper(Str::ascii($restaurantName)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return 'RES';
        }

        if (count($words) === 1) {
            return Str::substr($words[0], 0, 3);
        }

        return collect($words)->take(3)->map(fn (string $word): string => Str::substr($word, 0, 1))->implode('');
    }

    /** @param list<array{id: int, display_number: string}> $updates */
    private function updateDisplayNumbers(array $updates): void
    {
        $whenStatements = [];
        $bindings = [];
        $orderIds = [];
        foreach ($updates as $update) {
            $whenStatements[] = 'WHEN ? THEN ?';
            $bindings[] = $update['id'];
            $bindings[] = $update['display_number'];
            $orderIds[] = $update['id'];
        }

        $idPlaceholders = implode(', ', array_fill(0, count($orderIds), '?'));
        DB::update(
            'UPDATE restaurant_orders SET display_number = CASE id '.implode(' ', $whenStatements).' END WHERE id IN ('.$idPlaceholders.')',
            [...$bindings, ...$orderIds],
        );
    }
};
