<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('shopping_lists', 'purchase_date')) {
            Schema::table('shopping_lists', function (Blueprint $table) {
                $table->date('purchase_date')->nullable()->after('store_address');
            });

            DB::statement('UPDATE shopping_lists SET purchase_date = DATE(created_at) WHERE purchase_date IS NULL AND created_at IS NOT NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('shopping_lists', 'purchase_date')) {
            Schema::table('shopping_lists', function (Blueprint $table) {
                $table->dropColumn('purchase_date');
            });
        }
    }
};
