<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table): void {
            $table->unsignedInteger('theme_revision')->default(0);
        });

        Schema::create('theme_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->json('configuration');
            $table->text('description')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('restored_from_id')->nullable();
            $table->timestamps();
            $table->unique(['restaurant_id', 'revision']);
            $table->unique(['restaurant_id', 'id']);
            $table->foreign(['restaurant_id', 'restored_from_id'])
                ->references(['restaurant_id', 'id'])->on('theme_publications')->cascadeOnDelete();
        });

        DB::table('theme_publications')->insertUsing(
            ['restaurant_id', 'revision', 'configuration', 'description', 'created_at', 'updated_at'],
            DB::table('restaurants')->whereNotNull('published_at')
                ->select('id')
                ->selectRaw("0, COALESCE(theme_published, '{}'), description, published_at, published_at"),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('theme_publications');
        Schema::table('restaurants', fn (Blueprint $table) => $table->dropColumn('theme_revision'));
    }
};
