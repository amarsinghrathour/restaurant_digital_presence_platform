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
        Schema::create('restaurant_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('restaurant_id');
            $table->unsignedBigInteger('restaurant_order_id');
            $table->unsignedBigInteger('menu_item_id')->nullable();
            $table->unsignedBigInteger('menu_item_variant_id')->nullable();
            $table->string('menu_name', 120);
            $table->string('category_name', 120);
            $table->string('item_name', 160);
            $table->string('variant_name', 100)->nullable();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedBigInteger('line_total_minor');
            $table->timestamps();
            $table->unique(['restaurant_id', 'id']);
            $table->foreign(['restaurant_id', 'restaurant_order_id'], 'order_lines_tenant_order_fk')
                ->references(['restaurant_id', 'id'])->on('restaurant_orders')->cascadeOnDelete();
            $table->index(['restaurant_order_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('restaurant_order_lines');
    }
};
