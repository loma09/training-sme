<?php

namespace App\Services;

use App\Enums\TrainingRole;
use App\Models\TrainingAssignment;
use App\Models\TrainingBatch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

class TrainingReport
{
    public function __construct(private ComplianceQuery $query) {}

    /** @return array{rows: Collection, counts: Collection, total: int, page: int} */
    public function page(User $viewer, string $search, string $filter, int $requested, ?int $team = null, ?int $category = null): array
    {
        $query = $this->query->filtered($viewer, $search, $filter, $team, $category);
        $counts = (clone $query)->groupBy('report_status')->selectRaw('report_status, COUNT(*) as amount')
            ->pluck('amount', 'report_status')->map(fn ($count) => (int) $count);
        $total = $counts->sum();
        $page = max(1, min((int) ceil($total / 20), $requested));
        $ids = $this->query->ordered($query)->forPage($page, 20)->get();
        $rows = $this->details($viewer, $ids);

        return compact('rows', 'page', 'counts', 'total');
    }

    public function rows(User $viewer, string $search, string $filter, ?int $team = null, ?int $category = null): Collection
    {
        $rows = collect();
        $this->query->ordered($this->query->filtered($viewer, $search, $filter, $team, $category))
            ->chunk(250, function (Collection $ids) use ($viewer, $rows) {
                foreach ($this->details($viewer, $ids) as $row) {
                    $rows->push($row);
                }
            });

        return $rows;
    }

    private function details(User $viewer, Collection $items): Collection
    {
        $rows = collect();
        if ($items->isEmpty()) {
            return $rows;
        }
        $ids = $items->pluck('id');
        $assignments = TrainingAssignment::whereKey($ids->all())
            ->with(['member.department', 'member.team', 'trainingBatch.trainingCategory', 'member.manager', 'sme', 'trainingBatch.modules', 'moduleAttempts', 'latestAttempt'])
            ->get()->keyBy('id');
        $reviews = DB::table('behavior_reviews')->whereIn('training_assignment_id', $ids)->orderBy('month')->get()->groupBy('training_assignment_id');
        $attendance = DB::table('briefing_members as m')->join('briefings as b', 'm.briefing_id', '=', 'b.id')->whereNull('b.cancelled_at')->whereIn('training_assignment_id', $ids)->orderBy('b.starts_at')->get()->groupBy('training_assignment_id');
        foreach ($items as $item) {
            $a = $assignments->get($item->id);
            if (! $a) {
                continue;
            }
            $state = $item->report_status;
            $batch = $a->trainingBatch;
            $test = $a->postTestStatus($batch);
            $previousDone = true;
            $tasks = $reviews->get($a->id, collect())->map(function (object $review) use ($viewer, &$previousDone): array {
                $status = TrainingFollowUp::status($review, $previousDone);
                $canReview = $viewer->role === TrainingRole::Manager
                    && $previousDone
                    && in_array($status, ['Terlambat', 'Menunggu penilaian'], true);
                $previousDone = (bool) $review->completed_at;

                return ['month' => $review->month, 'due' => $review->due_on, 'opens' => $review->opens_on, 'status' => $status, 'rating' => $review->rating,
                    'completed' => $review->completed_at ? CarbonImmutable::parse($review->completed_at)->setTimezone(TrainingBatch::POST_TEST_TIMEZONE)->toDateString() : null,
                    'observation' => in_array($viewer->role, [TrainingRole::HrAdmin, TrainingRole::Manager, TrainingRole::SuperAdmin], true) ? $review->observation : null,
                    'href' => $canReview ? route('member.review', $review->id) : null];
            })->values();
            $rated = $tasks->pluck('rating')->filter(fn ($value): bool => $value !== null);
            $averageRating = $rated->isEmpty() ? null : round((float) $rated->avg(), 1);
            $modules = $batch->post_test_by_module ? $a->moduleResults($batch)->values() : collect();
            $scores = $batch->post_test_by_module ? $modules->map(fn ($m) => $m['name'].' · '.($m['score'] ?? '—').' ('.$m['attempts'].'×)')->values()->all() : [($a->latestAttempt?->score ?? '—').' ('.($a->latestAttempt?->number ?? 0).'×)'];
            $history = $attendance->get($a->id, collect())->map(fn ($m) => substr($m->starts_at, 0, 16).' '.($m->after_attempt_id ? 'Ulang' : 'Awal').' · '.match ($m->attendance) {
                'present' => 'Hadir','absent' => 'Tidak hadir',default => 'Belum dicatat'
            })->all();
            $manager = $a->member->manager;
            $progress = $viewer->role === TrainingRole::Manager ? [
                'memberId' => $a->member_id,
                'archived' => (bool) $batch->archived_at,
                'active' => ! $batch->archived_at && $test !== 'passed' && $batch->scheduled_on->toDateString() <= TrainingFollowUp::today(),
                'latestScore' => ($batch->post_test_by_module ? $a->moduleAttempts->first() : $a->latestAttempt)?->score,
                'modules' => $modules,
            ] : [];
            $final = $reviews->get($a->id, collect())->firstWhere('month', 3);
            $rows->push($progress + [
                'coaching' => $final ? $this->coaching($viewer, $final) : null,
                'id' => $a->id, 'member' => $a->member->name, 'department' => $a->member->department?->name, 'team' => $a->member->team?->name, 'category' => $batch->trainingCategory?->name, 'manager' => $manager?->role === TrainingRole::Manager && ! $manager->deactivated_at && $manager->hasLoginAccount() ? $manager->name : 'Belum ada atasan aktif', 'sme' => $a->sme->name, 'batch' => $batch->title, 'date' => $batch->scheduled_on->toDateString(), 'deadline' => $a->postTestDueOn($batch)?->toDateString(),
                'scores' => $scores, 'attendance' => $history ?: [$batch->requires_attendance ? 'Belum dijadwalkan' : 'Tidak diwajibkan'], 'threshold' => $batch->pass_score,
                'test' => match ($test) {
                    'passed' => 'Lulus','failed' => 'Belum lulus','overdue' => 'Lewat tenggat',default => 'Belum tes'
                },
                'status' => $state, 'averageRating' => $averageRating, 'tasks' => $tasks]);
        }

        return $rows;
    }

    private function coaching(User $viewer, object $review): ?array
    {
        if (! in_array($viewer->role, [TrainingRole::Manager, TrainingRole::HrAdmin, TrainingRole::SuperAdmin], true)
            || ! TrainingFollowUp::needsCoaching($review)) {
            return null;
        }

        return [
            'plan' => $review->coaching_plan,
            'due' => $review->coaching_due_on,
            'result' => $review->coaching_result,
            'completed' => $review->coaching_completed_at ? CarbonImmutable::parse($review->coaching_completed_at)->setTimezone(TrainingBatch::POST_TEST_TIMEZONE)->toDateString() : null,
            'late' => $review->coaching_due_on && ! $review->coaching_completed_at && $review->coaching_due_on < TrainingFollowUp::today(),
            'href' => $viewer->role === TrainingRole::Manager && ! $review->coaching_completed_at ? route('member.coaching', $review->id) : null,
        ];
    }

    public function export(Collection $rows, string $format): Response
    {
        $headings = ['Peserta', 'Departemen', 'Atasan', 'SME', 'Training', 'Jadwal', 'Tenggat', 'Sosialisasi (WIB)', 'Nilai (percobaan)', 'Minimal', 'Post-test', 'Bulan 1', 'Bulan 2', 'Bulan 3', 'Status', 'Tim saat ini', 'Kategori training'];
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($format === 'pdf') {
            $pdf = new Dompdf;
            $pdf->setPaper('A4', 'landscape');
            $pdf->loadHtml(view('member.compliance-pdf', compact('rows'))->render(), 'UTF-8');
            $pdf->render();

            return response($pdf->output(), 200, $headers + ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="kepatuhan.pdf"']);
        }
        $path = tempnam(sys_get_temp_dir(), 'kepatuhan');
        try {
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->addRow(Row::fromValues($headings));
            foreach ($rows as $row) {
                $months = $row['tasks']->map(fn (array $t) => trim($t['status'].' · '.$t['due'].' '.($t['rating'] ? $t['rating'].'/5 · '.$t['completed'].' '.$t['observation'] : '')))->all();
                $values = [$row['member'], $row['department'], $row['manager'], $row['sme'], $row['batch'], $row['date'], $row['deadline'], implode("\n", $row['attendance']), implode("\n", $row['scores']), $row['threshold'], $row['test'], ...array_pad($months, 3, ''), $row['status'], $row['team'], $row['category']];
                $writer->addRow(new Row(array_map(fn ($v) => new StringCell((string) $v, null), $values)));
            }
            $writer->close();
        } catch (\Throwable $error) {
            unlink($path);
            throw $error;
        }

        return response()->download($path, 'kepatuhan.xlsx', $headers)->deleteFileAfterSend();
    }
}
