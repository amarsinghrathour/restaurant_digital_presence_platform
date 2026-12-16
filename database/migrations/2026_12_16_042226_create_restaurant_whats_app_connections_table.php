<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_whats_app_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('business_account_id', 64)->nullable()->unique();
            $table->string('phone_number_id', 64)->nullable()->unique();
            $table->string('business_name', 160)->nullable();
            $table->string('display_phone_number', 40)->nullable();
            $table->text('access_token')->nullable();
            $table->string('status', 32)->default('disconnected');
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_whats_app_connections');
    }
};
