<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add active/inactive lifecycle, observation timestamp, and anomaly moderation fields to products_prices_stores.
     */
    public function up(): void
    {
        if (!Schema::hasTable('products_prices_stores')) {
            return;
        }

        Schema::table('products_prices_stores', function (Blueprint $table) {
            if (!Schema::hasColumn('products_prices_stores', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('price');
            }
            if (!Schema::hasColumn('products_prices_stores', 'recorded_at')) {
                $table->timestamp('recorded_at')->nullable()->after('is_active');
            }
            if (!Schema::hasColumn('products_prices_stores', 'validation_status')) {
                $table->string('validation_status', 32)->default('valid')->after('recorded_at');
            }
            if (!Schema::hasColumn('products_prices_stores', 'anomaly_reason')) {
                $table->string('anomaly_reason', 255)->nullable()->after('validation_status');
            }

            $table->index(['store_id', 'product_id', 'is_active'], 'idx_pps_store_product_active');
        });

        // Backfill recorded_at from created_at where null
        DB::table('products_prices_stores')
            ->whereNull('recorded_at')
            ->update(['recorded_at' => DB::raw('created_at')]);

        // Enforce single active price invariant on existing rows: only MAX(id) per (store_id, product_id) stays active
        $latestIds = DB::table('products_prices_stores')
            ->selectRaw('MAX(id) as max_id')
            ->groupBy('store_id', 'product_id')
            ->pluck('max_id')
            ->all();

        DB::table('products_prices_stores')->update(['is_active' => false]);

        if (!empty($latestIds)) {
            foreach (array_chunk($latestIds, 500) as $chunk) {
                DB::table('products_prices_stores')
                    ->whereIn('id', $chunk)
                    ->update(['is_active' => true]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('products_prices_stores')) {
            return;
        }

        Schema::table('products_prices_stores', function (Blueprint $table) {
            $table->dropIndex('idx_pps_store_product_active');
            $columns = array_filter(
                ['is_active', 'recorded_at', 'validation_status', 'anomaly_reason'],
                fn ($col) => Schema::hasColumn('products_prices_stores', $col)
            );
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
