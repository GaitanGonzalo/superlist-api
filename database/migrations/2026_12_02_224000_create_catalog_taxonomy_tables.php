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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->foreignId('user_creator_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->tinyInteger('deleted')->default(0);
            $table->timestamps();
        });

        Schema::create('rubros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')
                ->constrained('categories')
                ->cascadeOnDelete();
            $table->string('name', 150);
            $table->foreignId('user_creator_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->tinyInteger('deleted')->default(0);
            $table->timestamps();

            $table->unique(['category_id', 'name'], 'uq_rubros_category_name');
        });

        Schema::create('subrubros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rubro_id')
                ->constrained('rubros')
                ->cascadeOnDelete();
            $table->string('name', 150);
            $table->foreignId('user_creator_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->tinyInteger('deleted')->default(0);
            $table->timestamps();

            $table->unique(['rubro_id', 'name'], 'uq_subrubros_rubro_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subrubros');
        Schema::dropIfExists('rubros');
        Schema::dropIfExists('categories');
    }
};
