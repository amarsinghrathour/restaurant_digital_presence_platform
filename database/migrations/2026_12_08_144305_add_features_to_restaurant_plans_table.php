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
        Schema::table('restaurant_plans', function (Blueprint $table): void {
            $table->json('features')->nullable()->after('max_custom_domains');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_plans', function (Blueprint $table): void {
            $table->dropColumn('features');
        });
    }
};
