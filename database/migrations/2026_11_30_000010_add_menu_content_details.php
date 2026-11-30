<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_categories', function (Blueprint $table) {
            $table->text('description')->nullable();
        });
        Schema::table('menu_items', function (Blueprint $table) {
            $table->string('food_type', 20)->nullable();
            $table->unsignedSmallInteger('preparation_minutes')->nullable();
            $table->boolean('bestseller')->default(false);
            $table->boolean('featured')->default(false);
            $table->json('allergens')->nullable();
            $table->json('dietary_labels')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn(['food_type', 'preparation_minutes', 'bestseller', 'featured', 'allergens', 'dietary_labels']);
        });
        Schema::table('menu_categories', fn (Blueprint $table) => $table->dropColumn('description'));
    }
};
