<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 150);
            $table->date('scheduled_on');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('training_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('sme_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('member_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['training_batch_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_assignments');
        Schema::dropIfExists('training_batches');
    }
};
