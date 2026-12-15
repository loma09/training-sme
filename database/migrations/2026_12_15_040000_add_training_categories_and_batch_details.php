<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150)->unique();
            $table->timestamps();
        });

        Schema::table('training_batches', function (Blueprint $table): void {
            $table->foreignId('training_category_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('trainer', 150)->nullable();
            $table->string('location', 150)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('training_batches', function (Blueprint $table): void {
            $table->dropForeign(['training_category_id']);
        });

        Schema::table('training_batches', function (Blueprint $table): void {
            $table->dropColumn(['training_category_id', 'trainer', 'location']);
        });

        Schema::dropIfExists('training_categories');
    }
};
