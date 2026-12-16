<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_whats_app_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('restaurant_order_id')->nullable()->constrained('restaurant_orders')->nullOnDelete();
            $table->string('phone_number', 32);
            $table->string('purpose', 32)->default('order_updates');
            $table->string('action', 16);
            $table->string('notice_version', 40);
            $table->string('source', 32);
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['restaurant_id', 'phone_number', 'purpose', 'occurred_at'], 'wa_consent_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_whats_app_consents');
    }
};
