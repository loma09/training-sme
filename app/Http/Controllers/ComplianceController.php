<?php

namespace App\Http\Controllers;

use App\Enums\TrainingRole;
use App\Services\ComplianceQuery;
use App\Services\TrainingFollowUp;
use App\Services\TrainingReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function index(Request $request, TrainingReport $report, ComplianceQuery $query): \Inertia\Response
    {
        $filters = $this->filters($request);
        $page = $report->page($request->user(), $filters['q'], $filters['status'], $request->integer('page', 1), $filters['team'] ?: null, $filters['category'] ?: null);

        return Inertia::render('Compliance', ['filters' => $filters] + $page + $query->options($request->user()));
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
            $row = DB::table('behavior_reviews as r')->join('training_assignments as a', 'a.id', '=', 'r.training_assignment_id')->join('users as u', 'u.id', '=', 'a.member_id')->join('training_batches as b', 'b.id', '=', 'a.training_batch_id')
                ->whereNull('a.deleted_at')->whereNull('u.deactivated_at')->where('u.manager_id', auth()->id())->where('r.id', $review)->select('r.*')->lockForUpdate()->firstOrFail();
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
}
