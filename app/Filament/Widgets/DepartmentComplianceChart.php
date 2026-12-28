<?php

namespace App\Filament\Widgets;

use App\Enums\TrainingRole;
use App\Models\TrainingAssignment;
use App\Models\TrainingAttempt;
use App\Models\TrainingBatch;
use App\Models\TrainingModule;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;

class DepartmentComplianceChart extends Widget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = [
        'default' => 'full',
        'xl' => 7,
    ];

    protected string $view = 'filament.widgets.department-compliance';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = auth()->user();
        $isSme = $user?->role === TrainingRole::Sme;

        $today = today(TrainingBatch::POST_TEST_TIMEZONE)->toDateString();
        $group = $isSme ? 'batch.id' : 'member.department_id';
        $label = $isSme ? 'batch.title' : 'department.name';

        // Keep the same latest-attempt and current pass mark rules as postTestStatus().
        $latestScore = TrainingAttempt::query()
            ->select('score')
            ->whereColumn('training_assignment_id', 'training_assignments.id')
            ->latest('number')->limit(1);
        $moduleScore = (clone $latestScore)->whereColumn('training_module_id', 'training_modules.id');
        $lowestModuleScore = TrainingModule::query()
            ->whereColumn('training_modules.training_batch_id', 'batch.id')
            // A missing attempt must prevent a pass, even when all other modules passed.
            ->selectRaw("MIN(COALESCE(({$moduleScore->toSql()}), -1))", $moduleScore->getBindings());

        $scores = TrainingAssignment::query()
            ->join('training_batches as batch', 'batch.id', '=', 'training_assignments.training_batch_id')
            ->join('users as member', 'member.id', '=', 'training_assignments.member_id')
            ->leftJoin('departments as department', 'department.id', '=', 'member.department_id')
            ->whereNull('batch.archived_at')
            ->whereNull('member.deactivated_at')
            ->when($isSme, fn ($q) => $q->where('training_assignments.sme_id', $user->id))
            ->select(["{$group} as group_id", "{$label} as group_label"])
            ->addSelect(['training_assignments.id', 'batch.scheduled_on', 'batch.post_test_due_on', 'batch.post_test_by_module',
                'batch.pass_score', 'training_assignments.post_test_extended_until'])
            ->selectSub($latestScore->whereNull('training_module_id'), 'final_score')
            ->selectSub($lowestModuleScore, 'module_score');

        $assignments = DB::query()->fromSub($scores, 'scores')
            ->select('id', 'group_id', 'group_label')
            ->selectRaw("CASE
                WHEN DATE(scheduled_on) > ? THEN 'scheduled'
                WHEN (CASE WHEN post_test_by_module THEN module_score ELSE final_score END) >= pass_score THEN 'passed'
                WHEN DATE(post_test_due_on) < ? AND (post_test_extended_until IS NULL OR DATE(post_test_extended_until) < ?) THEN 'overdue'
                ELSE 'progress' END AS status", [$today, $today, $today]);

        $buckets = DB::query()->fromSub($assignments, 'results')
            ->select('group_id', 'group_label')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw("SUM(status = 'passed') AS passed, SUM(status = 'progress') AS progress")
            ->selectRaw("SUM(status = 'scheduled') AS scheduled, SUM(status = 'overdue') AS overdue")
            ->groupBy('group_id', 'group_label')
            ->orderByDesc('total')->orderByRaw('MIN(id)')
            ->limit($isSme ? 6 : 8)
            ->get()
            ->mapWithKeys(fn ($row) => [($row->group_id ?? 0) => [
                'label' => $isSme ? $row->group_label.' #'.$row->group_id : ($row->group_label ?? 'Tanpa departemen'),
                'passed' => (int) $row->passed,
                'progress' => (int) $row->progress,
                'scheduled' => (int) $row->scheduled,
                'overdue' => (int) $row->overdue,
                'total' => (int) $row->total,
            ]])->all();

        return [
            'heading' => $isSme ? 'Progres peserta per batch' : 'Progres pelatihan per departemen',
            'rows' => $buckets,
            'statuses' => [
                'passed' => 'Lulus',
                'progress' => 'Dalam proses',
                'scheduled' => 'Terjadwal',
                'overdue' => 'Terlambat',
            ],
        ];
    }
}
