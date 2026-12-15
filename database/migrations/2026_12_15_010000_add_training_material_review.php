<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_materials', function (Blueprint $table): void {
            $table->string('status', 16)->default('approved');
            $table->foreignId('submitted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('submission_token')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('training_materials', function (Blueprint $table): void {
            $table->dropForeign(['submitted_by_id']);
            $table->dropForeign(['reviewed_by_id']);
        });

        Schema::table('training_materials', function (Blueprint $table): void {
            $table->dropColumn(['status', 'submitted_by_id', 'submission_token', 'reviewed_by_id', 'reviewed_at', 'review_note']);
        });
    }
};
