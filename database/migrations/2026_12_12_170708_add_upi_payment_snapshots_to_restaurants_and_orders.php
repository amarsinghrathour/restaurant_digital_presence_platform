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
        Schema::table('restaurants', function (Blueprint $table): void {
            $table->string('upi_vpa', 255)->nullable();
            $table->unsignedSmallInteger('upi_payment_validity_minutes')->default(15);
        });

        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->string('payment_method', 24)->default('at_restaurant');
            $table->string('payment_status', 24)->default('not_required');
            $table->string('upi_vpa_snapshot', 255)->nullable();
            $table->string('upi_payee_name_snapshot', 255)->nullable();
            $table->timestamp('payment_due_at', 6)->nullable();
            $table->timestamp('payment_confirmed_at', 6)->nullable();
            $table->foreignId('payment_confirmed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_reference', 100)->nullable();
            $table->index(['restaurant_id', 'payment_status', 'payment_due_at'], 'orders_tenant_payment_queue_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropForeign(['payment_confirmed_by_user_id']);
            $table->dropIndex('orders_tenant_payment_queue_idx');
            $table->dropColumn([
                'payment_method', 'payment_status', 'upi_vpa_snapshot', 'upi_payee_name_snapshot',
                'payment_due_at', 'payment_confirmed_at', 'payment_confirmed_by_user_id', 'payment_reference',
            ]);
        });

        Schema::table('restaurants', function (Blueprint $table): void {
            $table->dropColumn(['upi_vpa', 'upi_payment_validity_minutes']);
        });
    }
};
