<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('restaurant_tables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_key')->unique();
            $table->string('name', 80);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['restaurant_id', 'name']);
            $table->unique(['restaurant_id', 'id']);
            $table->index(['restaurant_id', 'active', 'position', 'id']);
        });

        Schema::table('restaurant_qr_codes', function (Blueprint $table): void {
            $table->unsignedBigInteger('table_id')->nullable()->after('table_label');
            $table->foreign(['restaurant_id', 'table_id'], 'qr_codes_tenant_table_fk')
                ->references(['restaurant_id', 'id'])->on('restaurant_tables')->restrictOnDelete();
        });

        DB::table('restaurant_qr_codes')->where('destination', 'table')->whereNotNull('table_label')
            ->orderBy('id')->chunkById(100, function (Collection $codes): void {
                foreach ($codes as $code) {
                    $tableId = DB::table('restaurant_tables')
                        ->where('restaurant_id', $code->restaurant_id)
                        ->where('name', $code->table_label)
                        ->value('id');

                    if ($tableId === null) {
                        $tableId = DB::table('restaurant_tables')->insertGetId([
                            'restaurant_id' => $code->restaurant_id,
                            'public_key' => (string) Str::ulid(),
                            'name' => $code->table_label,
                            'active' => true,
                            'position' => 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    DB::table('restaurant_qr_codes')->where('id', $code->id)->update(['table_id' => $tableId]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_qr_codes', function (Blueprint $table): void {
            $table->dropForeign('qr_codes_tenant_table_fk');
            $table->dropColumn('table_id');
        });

        Schema::dropIfExists('restaurant_tables');
    }
};
