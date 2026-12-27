<?php

use Database\Seeders\MenuFeaturesSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('menu_groups') && Schema::hasTable('features')) {
            (new MenuFeaturesSeeder())->run();
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive: do not delete admin-customized menu features on rollback.
    }
};
