<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_modules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_batch_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->index(['training_batch_id', 'position']);
        });

        Schema::table('training_materials', function (Blueprint $table): void {
            $table->foreignId('training_module_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('training_materials', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('training_module_id');
        });

        Schema::dropIfExists('training_modules');
    }
};
