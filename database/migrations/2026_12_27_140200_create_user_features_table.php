<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('feature_id')->constrained('features')->cascadeOnDelete();
            $table->boolean('enabled');
            $table->timestamp('expires_at')->nullable()->index();
            $table->text('reason')->nullable();
            $table->string('updated_by', 255)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'feature_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_features');
    }
};
