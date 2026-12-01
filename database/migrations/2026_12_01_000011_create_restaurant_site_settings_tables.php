<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_site_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('intro')->nullable();
            $table->text('address')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('whatsapp', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('map_url', 2048)->nullable();
            $table->string('reservation_url', 2048)->nullable();
            $table->json('opening_hours')->nullable();
            $table->json('social_links')->nullable();
            $table->json('amenities')->nullable();
            $table->json('cuisines')->nullable();
            $table->json('payment_methods')->nullable();
            $table->timestamps();
        });

        Schema::create('restaurant_site_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->boolean('enabled')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('title', 120)->nullable();
            $table->text('body')->nullable();
            $table->timestamps();
            $table->unique(['restaurant_id', 'type']);
            $table->index(['restaurant_id', 'enabled', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_site_pages');
        Schema::dropIfExists('restaurant_site_profiles');
    }
};
