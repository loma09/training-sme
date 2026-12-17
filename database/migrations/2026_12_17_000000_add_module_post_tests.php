<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_batches', function (Blueprint $table): void {
            $table->boolean('post_test_by_module')->default(false);
        });

        Schema::table('training_questions', function (Blueprint $table): void {
            $table->foreignId('training_module_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['training_batch_id', 'training_module_id']);
        });

        Schema::table('training_attempts', function (Blueprint $table): void {
            $table->foreignId('training_module_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['training_assignment_id', 'training_module_id', 'score'], 'training_attempts_module_progress_index');
        });
    }

    public function down(): void
    {
        Schema::table('training_attempts', function (Blueprint $table): void {
            $table->dropIndex('training_attempts_module_progress_index');
            $table->dropConstrainedForeignId('training_module_id');
        });

        Schema::table('training_questions', function (Blueprint $table): void {
            $table->dropIndex(['training_batch_id', 'training_module_id']);
            $table->dropConstrainedForeignId('training_module_id');
        });

        Schema::table('training_batches', fn (Blueprint $table) => $table->dropColumn('post_test_by_module'));
    }
};
