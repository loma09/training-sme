<?php

namespace App\Services;

use App\Enums\TrainingRole;
use App\Models\TrainingAssignment;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ComplianceQuery
{
    public function filtered(User $viewer, string $search, string $filter, ?int $team = null, ?int $category = null): Builder
    {
        $today = TrainingFollowUp::today();
        $reviews = DB::table('behavior_reviews')
            ->select('training_assignment_id')
            ->selectRaw('COUNT(completed_at) as done_count')
            ->selectRaw('MAX(CASE WHEN month = 3 AND coaching_completed_at IS NULL THEN rating END) as final_rating')
            ->selectRaw('MIN(CASE WHEN completed_at IS NULL THEN opens_on END) as next_open')
            ->selectRaw('MIN(CASE WHEN completed_at IS NULL THEN due_on END) as next_due')
            ->groupBy('training_assignment_id');

        $passed = TrainingAssignment::query()->select('training_assignments.id')->withPassedPostTest();
        $query = TrainingAssignment::query()
            ->join('training_batches as b', 'b.id', '=', 'training_assignments.training_batch_id')
            ->leftJoinSub($reviews, 'r', 'r.training_assignment_id', '=', 'training_assignments.id')
            ->leftJoinSub($passed, 'passed', 'passed.id', '=', 'training_assignments.id')
            ->where(fn ($q) => $q->whereNull('b.archived_at')->orWhereNotNull('r.training_assignment_id'))
            ->whereHas('member', fn ($q) => $q->whereNull('deactivated_at'))
            ->when($category !== null, fn ($q) => $q->where('b.training_category_id', $category))
            ->when($team !== null, fn ($q) => $q->whereHas('member', fn ($u) => $u->where('team_id', $team)))
            ->select('training_assignments.id', 'training_assignments.member_id', 'b.training_category_id')
            ->selectRaw("CASE
                WHEN r.next_due < ? OR (passed.id IS NULL AND b.post_test_due_on < ?
                    AND (training_assignments.post_test_extended_until IS NULL OR training_assignments.post_test_extended_until < ?)) THEN 'Terlambat'
                WHEN passed.id IS NOT NULL AND r.done_count = 3 AND r.final_rating <= 2 THEN 'Perlu pembinaan'
                WHEN passed.id IS NOT NULL AND r.done_count = 3 THEN 'Selesai'
                WHEN r.next_open <= ? THEN 'Perlu penilaian'
                WHEN passed.id IS NOT NULL AND r.training_assignment_id IS NULL THEN 'Lulus sebelum evaluasi'
                WHEN passed.id IS NOT NULL THEN 'Evaluasi terjadwal'
                WHEN b.scheduled_on > ? THEN 'Terjadwal'
                ELSE 'Dalam pelatihan' END as report_status", array_fill(0, 5, $today));
        match ($viewer->role) {
            TrainingRole::SuperAdmin,TrainingRole::HrAdmin => null,
            TrainingRole::Manager => $query->whereHas('member', fn ($q) => $q->where('manager_id', $viewer->id)),
            TrainingRole::Sme => $query->where('training_assignments.sme_id', $viewer->id),
            TrainingRole::Member => $query->where('training_assignments.member_id', $viewer->id),
            default => abort(403)
        };
        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($q) => $q->whereHas('member', fn ($u) => $u->whereRaw("name like ? escape '!'", [$pattern])
                ->orWhereHas('department', fn ($d) => $d->whereRaw("name like ? escape '!'", [$pattern])))
                ->orWhereHas('trainingBatch', fn ($b) => $b->whereRaw("title like ? escape '!'", [$pattern])));
        }

        return DB::query()->fromSub($query, 'compliance')
            ->when($filter !== '', fn (Builder $q) => $q->where('report_status', $filter));
    }

    public function options(User $viewer): array
    {
        $visible = $this->filtered($viewer, '', '');
        $teams = DB::table('teams as t')
            ->join('departments as d', 'd.id', '=', 't.department_id')
            ->join('users as u', 'u.team_id', '=', 't.id')
            ->whereIn('u.id', (clone $visible)->select('member_id'))
            ->distinct()->orderBy('d.name')->orderBy('t.name')
            ->get(['t.id', 'd.name as department', 't.name'])
            ->map(fn ($team) => ['id' => $team->id, 'label' => $team->department.' · '.$team->name]);
        $categories = DB::table('training_categories')
            ->whereIn('id', $visible->select('training_category_id'))
            ->orderBy('name')->get(['id', 'name as label']);

        return compact('teams', 'categories');
    }

    public function ordered(Builder $query): Builder
    {
        return $query->orderByRaw("CASE report_status
            WHEN 'Terlambat' THEN 0 WHEN 'Perlu pembinaan' THEN 1 WHEN 'Perlu penilaian' THEN 2 ELSE 3 END")
            ->orderBy('id');
    }
}
