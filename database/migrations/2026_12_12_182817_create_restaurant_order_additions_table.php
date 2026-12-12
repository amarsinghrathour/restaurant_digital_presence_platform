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
        Schema::create('restaurant_order_additions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('restaurant_id');
            $table->unsignedBigInteger('restaurant_order_id');
            $table->char('submission_token_hash', 64);
            $table->timestamps();
            $table->unique(
                ['restaurant_id', 'restaurant_order_id', 'submission_token_hash'],
                'order_additions_tenant_order_token_uq',
            );
            $table->foreign(['restaurant_id', 'restaurant_order_id'], 'order_additions_tenant_order_fk')
                ->references(['restaurant_id', 'id'])->on('restaurant_orders')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('restaurant_order_additions');
    }
};
