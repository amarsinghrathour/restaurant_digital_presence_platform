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
        if (! Schema::hasColumn('restaurants', 'restaurant_plan_snapshot')) {
            Schema::table('restaurants', function (Blueprint $table): void {
                $table->json('restaurant_plan_snapshot')->nullable();
            });
        }

        DB::table('restaurants')->whereNull('restaurant_plan_snapshot')->orderBy('id')->chunkById(200, function (Collection $restaurants): void {
            foreach ($restaurants as $restaurant) {
                $plan = DB::table('restaurant_plans')->where('id', $restaurant->restaurant_plan_id)->first();
                if ($plan === null) {
                    throw new LogicException(sprintf(
                        'Restaurant %d has no matching plan record for snapshot backfill.',
                        $restaurant->id,
                    ));
                }

                DB::table('restaurants')->where('id', $restaurant->id)->update([
                    'restaurant_plan_snapshot' => json_encode([
                        'version' => 1,
                        'plan_id' => (int) $plan->id,
                        'name' => $plan->name,
                        'slug' => $plan->slug,
                        'description' => $plan->description,
                        'max_menus' => $plan->max_menus === null ? null : (int) $plan->max_menus,
                        'max_dishes' => $plan->max_dishes === null ? null : (int) $plan->max_dishes,
                        'max_staff' => $plan->max_staff === null ? null : (int) $plan->max_staff,
                        'max_qr_codes' => $plan->max_qr_codes === null ? null : (int) $plan->max_qr_codes,
                        'max_custom_domains' => $plan->max_custom_domains === null ? null : (int) $plan->max_custom_domains,
                        'assigned_at' => now()->toISOString(),
                    ], JSON_THROW_ON_ERROR),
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
            $table->dropColumn('restaurant_plan_snapshot');
        });
    }
};
