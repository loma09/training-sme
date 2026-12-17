<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['training_modules', 'training_questions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('authored_by_id')->nullable()->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['training_questions', 'training_modules'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropConstrainedForeignId('authored_by_id'));
        }
    }
};
