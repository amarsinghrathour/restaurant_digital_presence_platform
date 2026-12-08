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
        Schema::create('restaurant_plan_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_plan_id')->nullable()->constrained('restaurant_plans')->nullOnDelete();
            $table->foreignId('target_plan_id')->constrained('restaurant_plans')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('change_type', 16);
            $table->string('status', 16)->default('pending');
            $table->json('target_plan_snapshot')->nullable();
            $table->timestamp('requested_at', 6);
            $table->timestamp('reviewed_at', 6)->nullable();
            $table->timestamp('effective_at', 6)->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps(6);
            $table->index(['restaurant_id', 'status']);
            $table->index(['status', 'effective_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('restaurant_plan_changes');
    }
};
