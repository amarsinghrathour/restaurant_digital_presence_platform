<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 80)->unique();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedInteger('max_menus')->nullable();
            $table->unsignedInteger('max_dishes')->nullable();
            $table->unsignedInteger('max_staff')->nullable();
            $table->unsignedInteger('max_qr_codes')->nullable();
            $table->unsignedInteger('max_custom_domains')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        DB::table('restaurant_plans')->insert([
            [
                'name' => 'Starter', 'slug' => 'starter',
                'description' => 'Core tools for a single restaurant location.', 'position' => 1,
                'max_menus' => 3, 'max_dishes' => 100, 'max_staff' => 3,
                'max_qr_codes' => 5, 'max_custom_domains' => 0, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'name' => 'Growth', 'slug' => 'growth',
                'description' => 'Expanded capacity and one custom domain.', 'position' => 2,
                'max_menus' => 10, 'max_dishes' => 500, 'max_staff' => 15,
                'max_qr_codes' => 50, 'max_custom_domains' => 1, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'name' => 'Enterprise', 'slug' => 'enterprise',
                'description' => 'Flexible capacity for larger restaurant groups.', 'position' => 3,
                'max_menus' => null, 'max_dishes' => null, 'max_staff' => null,
                'max_qr_codes' => null, 'max_custom_domains' => null, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $starterId = DB::table('restaurant_plans')->where('slug', 'starter')->value('id');
        Schema::table('restaurants', function (Blueprint $table) use ($starterId): void {
            $table->foreignId('restaurant_plan_id')->default($starterId)->constrained('restaurant_plans');
        });
    }

    public function down(): void
    {
        Schema::table('restaurants', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('restaurant_plan_id');
        });

        Schema::dropIfExists('restaurant_plans');
    }
};
