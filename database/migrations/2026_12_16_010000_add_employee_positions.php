<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->foreignId('reports_to_id')->nullable()->constrained('positions')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['department_id', 'name']);
            $table->unique(['id', 'department_id']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('position_id')->nullable();
            $table->string('whatsapp_number', 20)->nullable();
            $table->foreign(['position_id', 'department_id'])
                ->references(['id', 'department_id'])->on('positions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['position_id', 'department_id']);
            $table->dropColumn(['position_id', 'whatsapp_number']);
        });

        Schema::dropIfExists('positions');
    }
};
