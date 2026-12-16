<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_whats_app_handoffs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('restaurant_order_id')->nullable()->constrained('restaurant_orders')->nullOnDelete();
            $table->string('phone_number', 32);
            $table->text('message');
            $table->string('status', 20)->default('open');
            $table->timestamp('requested_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['restaurant_id', 'status', 'requested_at'], 'wa_handoff_status_requested');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_whats_app_handoffs');
    }
};
