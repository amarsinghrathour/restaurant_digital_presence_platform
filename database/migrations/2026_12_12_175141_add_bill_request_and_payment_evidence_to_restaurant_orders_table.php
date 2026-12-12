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
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->timestamp('bill_requested_at', 6)->nullable()->after('payment_due_at');
            $table->string('payment_evidence_path', 255)->nullable()->after('payment_reference');
            $table->timestamp('payment_evidence_uploaded_at', 6)->nullable()->after('payment_evidence_path');
            $table->unsignedSmallInteger('payment_validity_minutes_snapshot')->nullable()->after('payment_evidence_uploaded_at');
        });

        DB::table('restaurant_orders')
            ->whereNull('bill_requested_at')
            ->update(['bill_requested_at' => DB::raw('COALESCE(payment_due_at, placed_at, CURRENT_TIMESTAMP(6))')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropColumn(['bill_requested_at', 'payment_evidence_path', 'payment_evidence_uploaded_at', 'payment_validity_minutes_snapshot']);
        });
    }
};
