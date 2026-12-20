<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add composite indexes on products_prices_stores for fast best-option and statistics queries.
     */
    public function up(): void
    {
        if (Schema::hasTable('products_prices_stores')) {
            Schema::table('products_prices_stores', function (Blueprint $table) {
                $table->index(['product_id', 'store_id', 'created_at'], 'idx_pps_product_store_created');
                $table->index(['store_id', 'product_id', 'id'], 'idx_pps_store_product_id');
                $table->index(['user_id', 'product_id', 'store_id'], 'idx_pps_user_product_store');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('products_prices_stores')) {
            Schema::table('products_prices_stores', function (Blueprint $table) {
                $table->dropIndex('idx_pps_product_store_created');
                $table->dropIndex('idx_pps_store_product_id');
                $table->dropIndex('idx_pps_user_product_store');
            });
        }
    }
};
