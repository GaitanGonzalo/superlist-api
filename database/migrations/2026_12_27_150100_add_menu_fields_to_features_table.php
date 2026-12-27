<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('features', function (Blueprint $table) {
            $table->boolean('is_menu')->default(false)->index()->after('is_active');
            $table->string('menu_route', 150)->nullable()->after('is_menu');
            $table->string('menu_icon', 80)->nullable()->after('menu_route');
            $table->foreignId('menu_group_id')
                ->nullable()
                ->after('menu_icon')
                ->constrained('menu_groups')
                ->nullOnDelete();
            $table->integer('menu_order')->default(0)->after('menu_group_id');
            $table->string('required_permission', 100)->nullable()->after('menu_order');
        });
    }

    public function down(): void
    {
        Schema::table('features', function (Blueprint $table) {
            $table->dropConstrainedForeignId('menu_group_id');
            $table->dropColumn([
                'is_menu',
                'menu_route',
                'menu_icon',
                'menu_order',
                'required_permission',
            ]);
        });
    }
};
