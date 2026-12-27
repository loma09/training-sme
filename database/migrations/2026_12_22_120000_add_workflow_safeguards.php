<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_assignments', function (Blueprint $table): void {
            $table->unsignedTinyInteger('extra_attempts')->default(0);
            $table->text('extra_attempt_reason')->nullable();
        });

        Schema::table('behavior_reviews', function (Blueprint $table): void {
            $table->date('escalated_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('behavior_reviews', function (Blueprint $table): void {
            $table->dropColumn('escalated_on');
        });

        Schema::table('training_assignments', function (Blueprint $table): void {
            $table->dropColumn(['extra_attempts', 'extra_attempt_reason']);
        });
    }
};
