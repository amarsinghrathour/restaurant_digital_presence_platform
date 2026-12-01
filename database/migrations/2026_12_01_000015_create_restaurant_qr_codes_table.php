<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_qr_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->ulid('key')->unique();
            $table->string('name', 100);
            $table->string('destination', 16);
            $table->unsignedBigInteger('menu_id')->nullable();
            $table->unsignedBigInteger('menu_category_id')->nullable();
            $table->string('table_label', 80)->nullable();
            $table->boolean('active')->default(true);
            $table->char('foreground', 7)->default('#000000');
            $table->char('background', 7)->default('#ffffff');
            $table->boolean('use_logo')->default(false);
            $table->timestamps();
            $table->index(['restaurant_id', 'active', 'id']);
            $table->unique(['restaurant_id', 'id']);
            $table->foreign(['restaurant_id', 'menu_id'], 'qr_codes_tenant_menu_fk')
                ->references(['restaurant_id', 'id'])->on('menus')->cascadeOnDelete();
            $table->foreign(['restaurant_id', 'menu_category_id'], 'qr_codes_tenant_category_fk')
                ->references(['restaurant_id', 'id'])->on('menu_categories')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_qr_codes');
    }
};
