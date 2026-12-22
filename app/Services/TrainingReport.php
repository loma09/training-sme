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
    public function rows(User $viewer, string $search, string $filter): Collection
    {
        $query = TrainingAssignment::whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at'))
            ->whereHas('member', fn ($q) => $q->whereNull('deactivated_at'))
            ->with(['member.department', 'member.manager', 'sme', 'trainingBatch.modules', 'moduleAttempts', 'latestAttempt']);
        match ($viewer->role) {
            TrainingRole::SuperAdmin,TrainingRole::HrAdmin => null,
            TrainingRole::Manager => $query->whereHas('member', fn ($q) => $q->where('manager_id', $viewer->id)),
            TrainingRole::Sme => $query->where('sme_id', $viewer->id),
            TrainingRole::Member => $query->where('member_id', $viewer->id),
            default => abort(403)
        };
        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($q) => $q->whereHas('member', fn ($u) => $u->whereRaw("name like ? escape '!'", [$pattern])
                ->orWhereHas('department', fn ($d) => $d->whereRaw("name like ? escape '!'", [$pattern])))
                ->orWhereHas('trainingBatch', fn ($b) => $b->whereRaw("title like ? escape '!'", [$pattern])));
        }
        $rows = collect();
        $query->chunkById(250, function ($assignments) use ($rows, $viewer, $filter): void {
            $ids = $assignments->modelKeys();
            $reviews = DB::table('behavior_reviews')->whereIn('training_assignment_id', $ids)->orderBy('month')->get()->groupBy('training_assignment_id');
            $attendance = DB::table('briefing_members as m')->join('briefings as b', 'm.briefing_id', '=', 'b.id')->whereNull('b.cancelled_at')->whereIn('training_assignment_id', $ids)->orderBy('b.starts_at')->get()->groupBy('training_assignment_id');
            foreach ($assignments as $a) {
                $batch = $a->trainingBatch;
                $test = $a->postTestStatus($batch);
                $tasks = $reviews->get($a->id, collect())->map(function (object $review) use ($viewer): array {
                    $status = TrainingFollowUp::status($review);

                    return ['month' => $review->month, 'due' => $review->due_on, 'opens' => $review->opens_on, 'status' => $status, 'rating' => $review->rating,
                        'completed' => $review->completed_at ? CarbonImmutable::parse($review->completed_at)->setTimezone(TrainingBatch::POST_TEST_TIMEZONE)->toDateString() : null,
                        'observation' => in_array($viewer->role, [TrainingRole::HrAdmin, TrainingRole::Manager, TrainingRole::SuperAdmin], true) ? $review->observation : null,
                        'href' => $viewer->role === TrainingRole::Manager && in_array($status, ['Terlambat', 'Menunggu penilaian']) ? route('member.review', $review->id) : null];
                })->values();
                $state = match (true) {
                    $test === 'overdue' || $tasks->contains('status', 'Terlambat') => 'Terlambat',
                    $test === 'passed' && $tasks->where('status', 'Selesai')->count() === 3 => 'Selesai',
                    $tasks->contains('status', 'Menunggu penilaian') => 'Perlu penilaian',
                    $test === 'passed' && $tasks->isEmpty() => 'Lulus sebelum evaluasi',
                    $test === 'passed' => 'Evaluasi terjadwal',
                    $batch->isUpcoming() => 'Terjadwal',
                    default => 'Dalam pelatihan'
                };
                if ($filter && $state !== $filter) {
                    continue;
                }
                $scores = $batch->post_test_by_module ? $a->moduleResults($batch)->map(fn ($m) => $m['name'].' · '.($m['score'] ?? '—').' ('.$m['attempts'].'×)')->values()->all() : [($a->latestAttempt?->score ?? '—').' ('.($a->latestAttempt?->number ?? 0).'×)'];
                $history = $attendance->get($a->id, collect())->map(fn ($m) => substr($m->starts_at, 0, 16).' '.($m->after_attempt_id ? 'Ulang' : 'Awal').' · '.match ($m->attendance) {
                    'present' => 'Hadir','absent' => 'Tidak hadir',default => 'Belum dicatat'
                })->all();
                $manager = $a->member->manager;
                $rows->push(['id' => $a->id, 'member' => $a->member->name, 'department' => $a->member->department?->name, 'manager' => $manager?->role === TrainingRole::Manager && ! $manager->deactivated_at && $manager->hasLoginAccount() ? $manager->name : 'Belum ada atasan aktif', 'sme' => $a->sme->name, 'batch' => $batch->title, 'date' => $batch->scheduled_on->toDateString(), 'deadline' => $a->postTestDueOn($batch)?->toDateString(),
                    'scores' => $scores, 'attendance' => $history ?: [$batch->requires_attendance ? 'Belum dijadwalkan' : 'Tidak diwajibkan'], 'threshold' => $batch->pass_score,
                    'test' => match ($test) {
                        'passed' => 'Lulus','failed' => 'Belum lulus','overdue' => 'Lewat tenggat',default => 'Belum tes'
                    },
                    'status' => $state, 'tasks' => $tasks]);
            }
        });

        return $rows->sortBy(fn (array $r) => match ($r['status']) {
            'Terlambat' => 0,'Perlu penilaian' => 1,default => 2
        })->values();
    }

    public function export(Collection $rows, string $format): Response
    {
        $headings = ['Peserta', 'Departemen', 'Atasan', 'SME', 'Training', 'Jadwal', 'Tenggat', 'Sosialisasi (WIB)', 'Nilai (percobaan)', 'Minimal', 'Post-test', 'Bulan 1', 'Bulan 2', 'Bulan 3', 'Status'];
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
                $values = [$row['member'], $row['department'], $row['manager'], $row['sme'], $row['batch'], $row['date'], $row['deadline'], implode("\n", $row['attendance']), implode("\n", $row['scores']), $row['threshold'], $row['test'], ...array_pad($months, 3, ''), $row['status']];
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
