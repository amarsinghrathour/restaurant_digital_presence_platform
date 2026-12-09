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
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->string('tax_mode', 12)->default('inclusive');
            $table->unsignedBigInteger('tax_total_minor')->default(0);
            $table->unsignedBigInteger('grand_total_minor')->default(0);
            $table->json('receipt_fields_snapshot')->nullable();
            $table->json('invoice_profile_snapshot')->nullable();
        });

        DB::table('restaurant_orders')->update(['grand_total_minor' => DB::raw('total_minor')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->dropColumn(['tax_mode', 'tax_total_minor', 'grand_total_minor', 'receipt_fields_snapshot', 'invoice_profile_snapshot']);
        });
    }
};
