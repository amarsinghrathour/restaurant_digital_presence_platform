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
        Schema::create('restaurant_domains', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('domain', 253)->unique();
            $table->char('verification_value_hash', 64);
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('tls_verified_at')->nullable();
            $table->timestamps();
            $table->index(['restaurant_id', 'verified_at', 'tls_verified_at'], 'restaurant_domains_verified_lookup_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('restaurant_domains');
    }
};
