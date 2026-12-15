<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_audit_entries', function (Blueprint $table): void {
            $table->string('ip_address', 45)->nullable()->after('actor_id');
            $table->unsignedBigInteger('subject_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('training_audit_entries', function (Blueprint $table): void {
            $table->dropColumn('ip_address');
            $table->unsignedBigInteger('subject_id')->nullable(false)->change();
        });
    }
};
