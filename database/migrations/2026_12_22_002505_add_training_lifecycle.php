<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t): void {
            $t->text('two_factor_secret')->nullable();
            $t->unsignedBigInteger('two_factor_counter')->nullable();
        });
        Schema::table('training_batches', function (Blueprint $t): void {
            $t->unsignedTinyInteger('pass_score')->default(70);
            $t->boolean('requires_attendance')->default(false);
        });
        Schema::table('training_attempts', fn (Blueprint $t) => $t->unsignedTinyInteger('pass_score')->default(70));
        Schema::create('briefings', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('training_batch_id')->constrained()->restrictOnDelete();
            $t->foreignId('sme_id')->constrained('users')->restrictOnDelete();
            $t->dateTime('starts_at')->index();
            $t->dateTime('ends_at');
            $t->string('location', 150);
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
        });
        Schema::create('briefing_members', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('briefing_id')->constrained()->restrictOnDelete();
            $t->foreignId('training_assignment_id')->constrained()->restrictOnDelete();
            $t->foreignId('after_attempt_id')->nullable()->constrained('training_attempts')->restrictOnDelete();
            $t->string('attendance', 12)->nullable();
            $t->foreignId('recorded_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('recorded_at')->nullable();
            $t->unique(['briefing_id', 'training_assignment_id']);
            $t->index(['training_assignment_id', 'after_attempt_id', 'attendance'], 'briefing_eligibility');
        });
        Schema::create('behavior_reviews', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('training_assignment_id')->constrained()->restrictOnDelete();
            $t->unsignedTinyInteger('month');
            $t->date('opens_on');
            $t->date('due_on')->index();
            $t->unsignedTinyInteger('rating')->nullable();
            $t->text('observation')->nullable();
            $t->foreignId('reviewed_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('completed_at')->nullable();
            $t->date('reminded_on')->nullable();
            $t->unique(['training_assignment_id', 'month']);
        });
        Schema::create('training_push_keys', function (Blueprint $t): void {
            $t->unsignedInteger('id')->primary();
            $t->text('credentials');
        });
        Schema::create('training_push_subscriptions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->char('endpoint_hash', 64)->unique();
            $t->text('subscription');
        });
    }

    public function down(): void
    {
        foreach (['training_push_keys', 'training_push_subscriptions', 'behavior_reviews', 'briefing_members', 'briefings'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('training_attempts', fn (Blueprint $t) => $t->dropColumn('pass_score'));
        Schema::table('training_batches', fn (Blueprint $t) => $t->dropColumn(['pass_score', 'requires_attendance']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['two_factor_secret', 'two_factor_counter']));
    }
};
