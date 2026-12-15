<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150)->unique();
            $table->timestamps();
        });

        Schema::create('teams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->timestamps();
            $table->unique(['department_id', 'name']);
            $table->unique(['id', 'department_id']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('employee_number', 50)->nullable()->unique();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->nullable();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreign(['team_id', 'department_id'])
                ->references(['id', 'department_id'])->on('teams')->cascadeOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['team_id', 'department_id']);
            $table->dropForeign(['department_id']);
            $table->dropForeign(['manager_id']);
            $table->dropUnique(['employee_number']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['employee_number', 'department_id', 'team_id', 'manager_id']);
        });

        Schema::dropIfExists('teams');
        Schema::dropIfExists('departments');
    }
};
