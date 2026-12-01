<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->ulid('public_id')->nullable()->unique();
        });

        DB::table('menu_items')->whereNull('public_id')->select('id')->chunkById(500, function ($items): void {
            foreach ($items as $item) {
                DB::table('menu_items')->where('id', $item->id)->update(['public_id' => (string) Str::ulid()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->dropUnique(['public_id']);
            $table->dropColumn('public_id');
        });
    }
};
