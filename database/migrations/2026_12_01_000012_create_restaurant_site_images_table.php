<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_site_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('menu_category_id')->nullable();
            $table->unsignedBigInteger('menu_item_id')->nullable();
            $table->ulid('key')->unique();
            $table->string('kind', 20);
            $table->string('alt', 180)->nullable();
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->foreign(['restaurant_id', 'menu_category_id'], 'site_images_category_fk')
                ->references(['restaurant_id', 'id'])->on('menu_categories')->cascadeOnDelete();
            $table->foreign(['restaurant_id', 'menu_item_id'], 'site_images_item_fk')
                ->references(['restaurant_id', 'id'])->on('menu_items')->cascadeOnDelete();
            $table->index(['restaurant_id', 'kind', 'position'], 'site_images_kind_position_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_site_images');
    }
};
