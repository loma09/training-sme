<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_material_reads', function (Blueprint $table): void {
            $table->foreignId('training_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('training_material_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->timestamp('completed_at');
            $table->primary(['training_assignment_id', 'training_material_id', 'version'], 'training_material_reads_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_material_reads');
    }
};
