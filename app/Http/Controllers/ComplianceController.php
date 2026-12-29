<?php

namespace App\Http\Controllers;

use App\Enums\TrainingRole;
use App\Models\User;
use App\Services\ComplianceQuery;
use App\Services\TrainingFollowUp;
use App\Services\TrainingReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ComplianceController extends Controller
{
    private function filters(Request $request): array
    {
        $request->validate(['team' => 'nullable|integer|min:1', 'category' => 'nullable|integer|min:1']);

        return ['team' => (string) $request->string('team'), 'category' => (string) $request->string('category'), 'q' => trim(mb_substr((string) $request->string('q'), 0, 150)), 'status' => (string) $request->string('status')];
    }

    public function team(Request $request, TrainingReport $report): \Inertia\Response
    {
        abort_unless($request->user()->role === TrainingRole::Manager, 403);

        $assignments = $report->rows($request->user(), '', '')
            ->map(fn (array $row) => Arr::only($row, [
                'id', 'memberId', 'member', 'batch', 'active', 'archived', 'status', 'test', 'latestScore',
                'threshold', 'deadline', 'modules', 'tasks', 'coaching',
            ]));
        $queue = $assignments->flatMap(fn (array $row) => $row['tasks']
            ->filter(fn (array $task) => $task['href'])
            ->map(fn (array $task) => ['assignmentId' => $row['id'], 'month' => $task['month'], 'due' => $task['due']]))
            ->sortBy('due')->values();

        return Inertia::render('Team', [
            'today' => TrainingFollowUp::today(),
            'assignments' => $assignments,
            'queue' => $queue,
            'employees' => User::query()
                ->where('manager_id', $request->user()->id)
                ->whereNull('deactivated_at')->with(['department:id,name', 'position:id,name'])
                ->orderBy('name')->get(['id', 'name', 'department_id', 'position_id'])
                ->map(fn (User $employee): array => [
                    'id' => $employee->id,
                    'name' => $employee->name,
                    'department' => $employee->department?->name,
                    'position' => $employee->position?->name,
                ]),
        ]);
    }

    public function index(Request $request, TrainingReport $report, ComplianceQuery $query): \Inertia\Response
    {
        $filters = $this->filters($request);
        $page = $report->page($request->user(), $filters['q'], $filters['status'], $request->integer('page', 1), $filters['team'] ?: null, $filters['category'] ?: null);

        return Inertia::render('Compliance', ['today' => TrainingFollowUp::today(), 'filters' => $filters] + $page + $query->options($request->user()));
    }

    public function export(Request $request, TrainingReport $report, string $format): Response
    {
        $filters = $this->filters($request);

        return $report->export($report->rows($request->user(), $filters['q'], $filters['status'], $filters['team'] ?: null, $filters['category'] ?: null), $format);
    }

    public function complete(Request $request, int $review): RedirectResponse
    {
        abort_unless($request->user()->role === TrainingRole::Manager, 403);
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'observation' => ['required', 'string', 'min:5', 'max:1500']], ['observation.min' => 'Tulis contoh perilaku minimal 5 karakter.']);
        DB::transaction(function () use ($data, $review): void {
            $row = $this->ownedReview($review);
            if ($row->completed_at || $row->opens_on > TrainingFollowUp::today()) {
                throw ValidationException::withMessages(['rating' => 'Evaluasi ini sudah selesai atau belum dibuka.']);
            }
            if ($row->month > 1) {
                $previousCompleted = DB::table('behavior_reviews')
                    ->where('training_assignment_id', $row->training_assignment_id)
                    ->where('month', $row->month - 1)
                    ->whereNotNull('completed_at')
                    ->exists();
                if (! $previousCompleted) {
                    throw ValidationException::withMessages(['rating' => 'Selesaikan evaluasi bulan '.($row->month - 1).' terlebih dahulu.']);
                }
            }
            DB::table('behavior_reviews')->where('id', $review)->update($data + ['completed_at' => now(), 'reviewed_by_id' => auth()->id()]);
            TrainingFollowUp::audit('BehaviorReview', $review, 'completed', ['month' => $row->month, 'rating' => $data['rating']]);
        });

        return back()->with('training_notice', 'Penilaian berhasil disimpan.');
    }

    public function coach(Request $request, int $review): RedirectResponse
    {
        abort_unless($request->user()->role === TrainingRole::Manager, 403);
        $planning = $request->input('phase') === 'plan';
        $rules = ['phase' => ['required', 'in:plan,result']];
        if ($planning) {
            $rules['plan'] = ['required', 'string', 'min:5', 'max:1500'];
            $rules['due'] = ['required', 'date_format:Y-m-d', 'after_or_equal:'.TrainingFollowUp::today()];
        } else {
            $rules['result'] = ['required', 'string', 'min:5', 'max:1500'];
        }
        $data = $request->validate($rules, [
            'due.after_or_equal' => 'Target pembinaan paling awal hari ini.',
            'plan.min' => 'Jelaskan rencana perbaikan minimal 5 karakter.',
            'result.min' => 'Jelaskan hasil pembinaan minimal 5 karakter.',
        ]);
        DB::transaction(function () use ($review, $planning, $data): void {
            $row = $this->ownedReview($review);
            if (! TrainingFollowUp::needsCoaching($row) || $row->coaching_completed_at || $planning !== is_null($row->coaching_plan)) {
                throw ValidationException::withMessages(['phase' => 'Tahap pembinaan sudah berubah atau tidak tersedia. Muat ulang halaman.']);
            }
            $changes = $planning
                ? ['coaching_plan' => $data['plan'], 'coaching_due_on' => $data['due']]
                : ['coaching_result' => $data['result'], 'coaching_completed_at' => now()];
            DB::table('behavior_reviews')->where('id', $review)->update($changes);
            TrainingFollowUp::audit('BehaviorReview', $review, $planning ? 'coaching_planned' : 'coaching_completed', [
                'due_on' => $changes['coaching_due_on'] ?? $row->coaching_due_on,
            ]);
        });

        return back()->with('training_notice', $planning ? 'Rencana pembinaan tersimpan.' : 'Pembinaan selesai. Hasil sudah tersimpan.');
    }

    private function ownedReview(int $review): object
    {
        return DB::table('behavior_reviews as r')
            ->join('training_assignments as a', 'a.id', '=', 'r.training_assignment_id')
            ->join('users as u', 'u.id', '=', 'a.member_id')
            ->join('training_batches as b', 'b.id', '=', 'a.training_batch_id')
            ->whereNull('a.deleted_at')->whereNull('u.deactivated_at')->where('u.manager_id', auth()->id())->where('r.id', $review)->select('r.*')->lockForUpdate()->firstOrFail();
    }
}
