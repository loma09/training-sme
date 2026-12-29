<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('behavior_reviews', function (Blueprint $table) {
            $table->text('coaching_plan')->nullable();
            $table->date('coaching_due_on')->nullable();
            $table->text('coaching_result')->nullable();
            $table->timestamp('coaching_completed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('behavior_reviews', function (Blueprint $table) {
            $table->dropColumn(['coaching_plan', 'coaching_due_on', 'coaching_result', 'coaching_completed_at']);
        });
    }
};
