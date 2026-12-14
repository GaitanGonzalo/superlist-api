<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('shopping_list_items')) {
            Schema::table('shopping_list_items', function (Blueprint $table) {
                $table->bigInteger('product_id')->nullable()->default(null)->change();
                $table->decimal('price', 10, 2)->default(0.00)->change();
                $table->tinyInteger('is_purchased')->default(0)->change();
                $table->tinyInteger('deleted')->default(0)->change();
            });
        }

        if (Schema::hasTable('shopping_lists')) {
            Schema::table('shopping_lists', function (Blueprint $table) {
                $table->decimal('total_spent', 10, 2)->default(0.00)->change();
                $table->decimal('actual_total', 10, 2)->default(0.00)->change();
            });
        }

        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                $table->integer('weight')->default(0)->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep safe nullable/default column attributes on rollback to avoid breaking existing free-text items.
    }
};
