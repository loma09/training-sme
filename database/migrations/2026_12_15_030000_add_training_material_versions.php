<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_materials', function (Blueprint $table): void {
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('submitted_at')->nullable();
        });

        Schema::create('training_material_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_material_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('title');
            $table->string('pdf_path');
            $table->string('source_path')->nullable();
            $table->string('status', 16);
            $table->foreignId('submitted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->unique(['training_material_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_material_versions');

        Schema::table('training_materials', function (Blueprint $table): void {
            $table->dropColumn(['version', 'submitted_at']);
        });
    }
};
