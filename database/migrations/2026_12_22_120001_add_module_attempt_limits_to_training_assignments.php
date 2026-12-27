<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_assignments', function (Blueprint $table) {
            $table->json('module_extra_attempts')->nullable();
        });

        // Older grants have no module ID. Preserve used retries and any outstanding
        // grant on the last failed module, without crediting untouched modules.
        DB::table('training_assignments')->where('extra_attempts', '>', 0)
            ->whereIn('training_batch_id', DB::table('training_batches')->where('post_test_by_module', true)->select('id'))
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $attempts = DB::table('training_attempts')->where('training_assignment_id', $row->id)
                        ->whereNotNull('training_module_id')->orderByDesc('number')->get();
                    $latest = $attempts->first();
                    if (! $latest) {
                        continue;
                    }
                    $bonuses = $attempts->countBy('training_module_id')->map(fn ($n) => max(0, $n - 3))->filter()->all();
                    $left = $row->extra_attempts - array_sum($bonuses);
                    if ($left > 0 && $latest->score < $latest->pass_score) {
                        $id = $latest->training_module_id;
                        $bonuses[$id] = ($bonuses[$id] ?? 0) + $left;
                    }
                    DB::table('training_assignments')->where('id', $row->id)->update(['module_extra_attempts' => json_encode($bonuses, JSON_THROW_ON_ERROR)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('training_assignments', fn (Blueprint $table) => $table->dropColumn('module_extra_attempts'));
    }
};
