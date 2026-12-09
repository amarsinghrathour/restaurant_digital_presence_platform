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
        Schema::create('restaurant_order_taxes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('restaurant_id');
            $table->unsignedBigInteger('restaurant_order_id');
            $table->string('key', 40);
            $table->string('label', 80);
            $table->unsignedInteger('rate_basis_points');
            $table->unsignedBigInteger('taxable_minor');
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
            $table->unique(['restaurant_id', 'restaurant_order_id', 'key'], 'order_taxes_order_key_unique');
            $table->foreign(['restaurant_id', 'restaurant_order_id'], 'order_taxes_tenant_order_fk')
                ->references(['restaurant_id', 'id'])->on('restaurant_orders')->cascadeOnDelete();
            $table->index(['restaurant_order_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('restaurant_order_taxes');
    }
};
