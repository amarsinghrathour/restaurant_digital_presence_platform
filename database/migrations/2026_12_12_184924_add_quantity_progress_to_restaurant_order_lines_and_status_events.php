<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('restaurant_order_lines', function (Blueprint $table): void {
            $table->unsignedInteger('submitted_quantity')->default(0)->after('quantity');
            $table->unsignedInteger('preparing_quantity')->default(0)->after('submitted_quantity');
            $table->unsignedInteger('ready_quantity')->default(0)->after('preparing_quantity');
            $table->unsignedInteger('served_quantity')->default(0)->after('ready_quantity');
        });

        foreach (['submitted', 'preparing', 'ready', 'served'] as $status) {
            DB::table('restaurant_order_lines')->where('status', $status)->update([
                $status.'_quantity' => DB::raw('quantity'),
            ]);
        }

        Schema::table('restaurant_order_status_events', function (Blueprint $table): void {
            // Historical events predate quantity-level tracking, so their quantity is unknown.
            $table->unsignedInteger('quantity')->nullable()->after('to_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_order_status_events', function (Blueprint $table): void {
            $table->dropColumn('quantity');
        });

        Schema::table('restaurant_order_lines', function (Blueprint $table): void {
            $table->dropColumn([
                'submitted_quantity',
                'preparing_quantity',
                'ready_quantity',
                'served_quantity',
            ]);
        });
    }
};
