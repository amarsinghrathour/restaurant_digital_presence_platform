<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->unsignedInteger('discount_price_minor')->nullable();
        });

        Schema::create('menu_item_variants', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('restaurant_id');
            $table->unsignedBigInteger('menu_item_id');
            $table->string('name', 100);
            $table->unsignedInteger('price_minor');
            $table->unsignedInteger('discount_price_minor')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['restaurant_id', 'menu_item_id', 'id'], 'menu_variants_tenant_item_id_unique');
            $table->foreign(['restaurant_id', 'menu_item_id'], 'menu_variants_tenant_item_fk')
                ->references(['restaurant_id', 'id'])->on('menu_items')->restrictOnDelete();
            $table->index('menu_item_id');
        });

        Schema::create('menu_price_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('restaurant_id');
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedBigInteger('menu_item_variant_id')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('previous_price_minor')->nullable();
            $table->unsignedInteger('previous_discount_price_minor')->nullable();
            $table->unsignedInteger('price_minor');
            $table->unsignedInteger('discount_price_minor')->nullable();
            $table->string('source', 16);
            $table->timestamp('created_at');
            $table->index(['restaurant_id', 'id']);
            $this->declareTargetReferences($table, 'price_changes');
        });

        Schema::create('menu_scheduled_prices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('restaurant_id');
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedBigInteger('menu_item_variant_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('price_minor');
            $table->unsignedInteger('discount_price_minor')->nullable();
            $table->dateTime('effective_at');
            $table->string('status', 12)->default('pending');
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['status', 'effective_at']);
            $table->index(['restaurant_id', 'menu_item_id', 'status', 'effective_at'], 'scheduled_prices_tenant_item_due_index');
            $this->declareTargetReferences($table, 'scheduled_prices');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_scheduled_prices');
        Schema::dropIfExists('menu_price_changes');
        Schema::dropIfExists('menu_item_variants');

        Schema::table('menu_items', function (Blueprint $table): void {
            $table->dropColumn('discount_price_minor');
        });
    }

    private function declareTargetReferences(Blueprint $table, string $prefix): void
    {
        $table->foreign(['restaurant_id', 'menu_item_id'], $prefix.'_tenant_item_fk')
            ->references(['restaurant_id', 'id'])->on('menu_items')->restrictOnDelete();
        $table->foreign(['restaurant_id', 'menu_item_id', 'menu_item_variant_id'], $prefix.'_tenant_variant_fk')
            ->references(['restaurant_id', 'menu_item_id', 'id'])->on('menu_item_variants')->restrictOnDelete();
    }
};
