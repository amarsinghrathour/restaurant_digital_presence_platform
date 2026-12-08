<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->timestamp('status_updated_at', 6)->nullable()->after('status');
        });

        Schema::table('restaurant_order_lines', function (Blueprint $table): void {
            $table->string('status', 20)->default('submitted')->after('quantity');
            $table->timestamp('status_updated_at', 6)->nullable()->after('status');
            $table->unique(['restaurant_id', 'restaurant_order_id', 'id'], 'order_lines_tenant_order_line_uq');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The status-events migration uses this composite index in its tenant/order/line foreign key.
        Schema::dropIfExists('restaurant_order_status_events');

        Schema::table('restaurant_order_lines', function (Blueprint $table): void {
            // This remains necessary as the child-side index for the tenant/order foreign key.
            $table->index(['restaurant_id', 'restaurant_order_id'], 'restaurant_order_lines_tenant_order_idx');
            $table->dropUnique('order_lines_tenant_order_line_uq');
            $table->dropColumn(['status', 'status_updated_at']);
        });

        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropColumn('status_updated_at');
        });
    }
};
