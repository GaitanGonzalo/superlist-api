<?php

use App\Support\TextNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Normalize existing store and product descriptive text columns to UTF-8 UPPERCASE.
     * Preserves immutable historical price records in products_prices_stores.
     */
    public function up(): void
    {
        if (Schema::hasTable('stores')) {
            DB::table('stores')
                ->select(['id', 'name', 'razon_social', 'address', 'cp'])
                ->orderBy('id')
                ->chunkById(500, function ($rows) {
                    foreach ($rows as $row) {
                        $updates = [];
                        foreach (['name', 'razon_social', 'address', 'cp'] as $field) {
                            $current = $row->{$field};
                            if (is_string($current)) {
                                $normalized = TextNormalizer::upper($current);
                                if ($normalized !== $current) {
                                    $updates[$field] = $normalized;
                                }
                            }
                        }

                        if (!empty($updates)) {
                            DB::table('stores')
                                ->where('id', $row->id)
                                ->update($updates);
                        }
                    }
                });
        }

        if (Schema::hasTable('products')) {
            $now = now();
            DB::table('products')
                ->select(['id', 'name', 'caracteristics', 'um'])
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($now) {
                    foreach ($rows as $row) {
                        $updates = [];
                        foreach (['name', 'caracteristics', 'um'] as $field) {
                            $current = $row->{$field};
                            if (is_string($current)) {
                                $normalized = TextNormalizer::upper($current);
                                if ($normalized !== $current) {
                                    $updates[$field] = $normalized;
                                }
                            }
                        }

                        if (!empty($updates)) {
                            $updates['updated_at'] = $now;
                            DB::table('products')
                                ->where('id', $row->id)
                                ->update($updates);
                        }
                    }
                });
        }
    }

    /**
     * Case normalization is non-reversible; down() is intentionally a no-op.
     */
    public function down(): void
    {
        // Intentional no-op
    }
};
