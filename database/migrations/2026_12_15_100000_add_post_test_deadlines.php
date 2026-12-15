<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_batches', function (Blueprint $table): void {
            $table->date('post_test_due_on')->nullable();
        });

        Schema::table('training_assignments', function (Blueprint $table): void {
            $table->date('post_test_extended_until')->nullable();
            $table->text('post_test_extension_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('training_assignments', function (Blueprint $table): void {
            $table->dropColumn(['post_test_extended_until', 'post_test_extension_reason']);
        });

        Schema::table('training_batches', function (Blueprint $table): void {
            $table->dropColumn('post_test_due_on');
        });
    }
};
