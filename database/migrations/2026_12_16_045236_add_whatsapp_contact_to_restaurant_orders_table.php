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
            $table->string('customer_phone_e164', 16)->nullable()->after('table_name');
            $table->boolean('whatsapp_order_updates_opt_in')->default(false)->after('customer_phone_e164');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropColumn(['customer_phone_e164', 'whatsapp_order_updates_opt_in']);
        });
    }
};
