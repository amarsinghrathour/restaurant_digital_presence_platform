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
        Schema::create('restaurant_order_status_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('restaurant_id');
            $table->unsignedBigInteger('restaurant_order_id');
            $table->unsignedBigInteger('restaurant_order_line_id');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 20);
            $table->string('to_status', 20);
            $table->timestamp('changed_at', 6);
            $table->foreign(['restaurant_id', 'restaurant_order_id'], 'order_status_events_tenant_order_fk')
                ->references(['restaurant_id', 'id'])->on('restaurant_orders')->cascadeOnDelete();
            $table->foreign(['restaurant_id', 'restaurant_order_id', 'restaurant_order_line_id'], 'order_status_events_tenant_order_line_fk')
                ->references(['restaurant_id', 'restaurant_order_id', 'id'])->on('restaurant_order_lines')->cascadeOnDelete();
            $table->index(['restaurant_order_id', 'restaurant_order_line_id', 'changed_at'], 'order_status_events_order_line_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('restaurant_order_status_events');
    }
};
