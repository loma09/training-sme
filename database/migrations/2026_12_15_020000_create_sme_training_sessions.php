<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sme_training_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('sme_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('previous_session_id')->nullable()->constrained('sme_training_sessions')->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('scheduled_on');
            $table->string('status', 16)->default('scheduled');
            $table->text('reason')->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamps();
            $table->unique(['training_batch_id', 'sme_id', 'number']);
        });

        $appointments = DB::table('training_assignments as assignment')
            ->join('training_batches as batch', 'batch.id', '=', 'assignment.training_batch_id')
            ->whereNull('assignment.deleted_at')
            ->select('assignment.training_batch_id', 'assignment.sme_id')
            ->selectRaw('1 as number')
            ->addSelect('batch.scheduled_on')
            ->distinct();

        DB::table('sme_training_sessions')->insertUsing(['training_batch_id', 'sme_id', 'number', 'scheduled_on'], $appointments);
    }

    public function down(): void
    {
        Schema::dropIfExists('sme_training_sessions');
    }
};
