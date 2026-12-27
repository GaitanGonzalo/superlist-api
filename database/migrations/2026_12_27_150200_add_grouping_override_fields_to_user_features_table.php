<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_features', function (Blueprint $table) {
            $table->string('group_override_mode', 20)->default('inherit')->after('enabled');
            $table->foreignId('menu_group_id')
                ->nullable()
                ->after('group_override_mode')
                ->constrained('menu_groups')
                ->nullOnDelete();
            $table->integer('menu_order')->nullable()->after('menu_group_id');
        });
    }

    public function down(): void
    {
        Schema::table('user_features', function (Blueprint $table) {
            $table->dropConstrainedForeignId('menu_group_id');
            $table->dropColumn([
                'group_override_mode',
                'menu_order',
            ]);
        });
    }
};
