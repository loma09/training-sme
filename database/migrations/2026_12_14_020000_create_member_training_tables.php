<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_batch_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->string('pdf_path');
            $table->string('source_path')->nullable();
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->unique(['training_batch_id', 'position']);
        });

        Schema::create('training_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_batch_id')->constrained()->restrictOnDelete();
            $table->text('prompt');
            $table->json('choices');
            $table->unsignedSmallInteger('correct_index');
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->unique(['training_batch_id', 'position']);
        });

        Schema::create('training_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_assignment_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->unsignedTinyInteger('score');
            $table->json('answers');
            $table->timestamps();
            $table->unique(['training_assignment_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_attempts');
        Schema::dropIfExists('training_questions');
        Schema::dropIfExists('training_materials');
    }
};
