<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->string('timezone', 64)->default('Asia/Kolkata');
        });

        Schema::create('availability_windows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('menu_id')->nullable();
            $table->unsignedBigInteger('menu_category_id')->nullable();
            $table->foreign(['restaurant_id', 'menu_id'], 'availability_menu_tenant_fk')
                ->references(['restaurant_id', 'id'])->on('menus')->cascadeOnDelete();
            $table->foreign(['restaurant_id', 'menu_category_id'], 'availability_category_tenant_fk')
                ->references(['restaurant_id', 'id'])->on('menu_categories')->cascadeOnDelete();
            $table->unsignedTinyInteger('iso_weekday')->nullable();
            $table->date('local_date')->nullable();
            $table->unsignedSmallInteger('starts_at_minute')->nullable();
            $table->unsignedSmallInteger('ends_at_minute')->nullable();
            $table->timestamps();
            $table->index(['restaurant_id', 'menu_id', 'local_date'], 'availability_menu_date');
            $table->index(['restaurant_id', 'menu_category_id', 'local_date'], 'availability_category_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_windows');

        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn('timezone');
        });
    }
};
