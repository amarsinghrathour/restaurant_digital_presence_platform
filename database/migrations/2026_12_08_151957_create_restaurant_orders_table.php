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
        Schema::create('restaurant_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('restaurant_table_id');
            $table->unsignedBigInteger('menu_id')->nullable();
            $table->string('order_number', 30);
            $table->char('request_token_hash', 64);
            $table->string('status', 20)->default('submitted');
            $table->string('restaurant_name');
            $table->string('menu_name', 120);
            $table->string('table_name', 80);
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('total_minor');
            $table->timestamp('placed_at', 6);
            $table->timestamps();
            $table->unique(['restaurant_id', 'id']);
            $table->unique(['restaurant_id', 'order_number']);
            $table->unique('request_token_hash');
            $table->foreign(['restaurant_id', 'restaurant_table_id'], 'orders_tenant_table_fk')
                ->references(['restaurant_id', 'id'])->on('restaurant_tables')->restrictOnDelete();
            $table->index(['restaurant_id', 'status', 'placed_at'], 'orders_tenant_queue_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('restaurant_orders');
    }
};
