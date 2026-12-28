<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shopping_list_items', function (Blueprint $table) {
            $table->decimal('quantity', 10, 3)->default(1)->change();
            if (!Schema::hasColumn('shopping_list_items', 'unit')) {
                $table->string('unit', 10)->default('u')->after('quantity');
            }
        });
    }

    public function down(): void
    {
        Schema::table('shopping_list_items', function (Blueprint $table) {
            if (Schema::hasColumn('shopping_list_items', 'unit')) {
                $table->dropColumn('unit');
            }
            $table->integer('quantity')->default(1)->change();
        });
    }
};
