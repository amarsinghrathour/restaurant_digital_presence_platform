<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('restaurant_plans', 'duration_days')) {
            Schema::table('restaurant_plans', function (Blueprint $table): void {
                $table->unsignedSmallInteger('duration_days')->default(30)->after('position');
            });
        }

        if (! Schema::hasColumn('restaurants', 'plan_expires_at')) {
            Schema::table('restaurants', function (Blueprint $table): void {
                $table->timestamp('plan_expires_at', 6)->nullable()->after('restaurant_plan_snapshot');
            });
        }

        DB::table('restaurants')->orderBy('id')->chunkById(200, function (Collection $restaurants): void {
            foreach ($restaurants as $restaurant) {
                $plan = DB::table('restaurant_plans')->where('id', $restaurant->restaurant_plan_id)->first();
                if ($plan === null) {
                    throw new LogicException(sprintf('Restaurant %d has no matching plan for term backfill.', $restaurant->id));
                }

                $snapshot = json_decode($restaurant->restaurant_plan_snapshot, true, 512, JSON_THROW_ON_ERROR);
                $snapshot['duration_days'] = (int) $plan->duration_days;
                DB::table('restaurants')->where('id', $restaurant->id)->update([
                    'restaurant_plan_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                ]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurants', function (Blueprint $table): void {
            $table->dropColumn('plan_expires_at');
        });

        Schema::table('restaurant_plans', function (Blueprint $table): void {
            $table->dropColumn('duration_days');
        });
    }
};
