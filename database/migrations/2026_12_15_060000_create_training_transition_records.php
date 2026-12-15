<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_transition_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_assignment_id')->unique()->constrained()->restrictOnDelete();
            $table->string('attendance', 12);
            $table->decimal('score', 5, 2)->nullable();
            $table->foreignId('imported_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_transition_records');
    }
};
