<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_qr_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('qr_code_id')->nullable();
            $table->foreign(['restaurant_id', 'qr_code_id'], 'restaurant_qr_scans_restaurant_code_foreign')
                ->references(['restaurant_id', 'id'])->on('restaurant_qr_codes')->cascadeOnDelete();
            $table->string('qr_type', 12);
            $table->string('destination', 16)->nullable();
            $table->timestamp('scanned_at');
            $table->date('scan_date');
            $table->char('visitor_key', 64)->nullable();
            $table->string('device', 12);
            $table->string('referrer_host', 253)->nullable();
            $table->index(['restaurant_id', 'scan_date']);
            $table->index(['restaurant_id', 'qr_code_id', 'scan_date']);
            $table->index(['scanned_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_qr_scans');
    }
};
