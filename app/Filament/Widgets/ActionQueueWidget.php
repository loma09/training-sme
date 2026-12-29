<?php

namespace App\Filament\Widgets;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource;
use App\Models\SmeTrainingSession;
use App\Models\TrainingAssignment;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use App\Services\TrainingFollowUp;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ActionQueueWidget extends Widget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = [
        'default' => 'full',
        'xl' => 5,
    ];

    protected string $view = 'filament.widgets.action-queue';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = auth()->user();
        $isSme = $user?->role === TrainingRole::Sme;
        $items = $isSme ? $this->smeItems($user->id) : $this->adminItems();

        $upcoming = empty($items)
            ? TrainingBatchResource::getEloquentQuery()
                ->whereNull('archived_at')
                ->whereDate('scheduled_on', '>', TrainingFollowUp::today())
                ->orderBy('scheduled_on')
                ->orderBy('id')
                ->limit(3)
                ->get(['id', 'title', 'scheduled_on', 'location'])
            : collect();

        return [
            'heading' => $upcoming->isEmpty() ? 'Perlu tindakan' : 'Jadwal terdekat',
            'upcoming' => $upcoming,
            'items' => $items,
        ];
    }

    /**
     * @return list<array{title: string, meta: string, badge: string, tone: string, href: string}>
     */
    private function smeItems(int $smeId): array
    {
        $items = [];

        $revisions = TrainingMaterial::query()
            ->where('submitted_by_id', $smeId)
            ->where('status', TrainingMaterial::REJECTED)
            ->whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at'))
            ->with('trainingBatch:id,title')
            ->latest('reviewed_at')
            ->limit(4)
            ->get();

        foreach ($revisions as $material) {
            $note = $material->review_note ? Str::limit($material->review_note, 68) : 'Periksa catatan revisi dari HR.';
            $items[] = [
                'title' => $material->title,
                'meta' => $material->trainingBatch->title.' — '.$note,
                'badge' => 'Revisi materi',
                'tone' => 'danger',
                'href' => TrainingBatchResource::getUrl('materials', ['record' => $material->training_batch_id]),
            ];
        }

        $batchesNeedingMaterial = TrainingBatch::query()
            ->whereNull('archived_at')
            ->whereHas('assignments', fn ($q) => $q->where('sme_id', $smeId))
            ->whereHas('smeSessions', fn ($q) => $q->where('sme_id', $smeId)->where('status', SmeTrainingSession::ATTENDED))
            ->whereDoesntHave('materials', fn ($q) => $q->where('submitted_by_id', $smeId))
            ->orderBy('scheduled_on')
            ->limit(3)
            ->get(['id', 'title', 'scheduled_on']);

        foreach ($batchesNeedingMaterial as $batch) {
            $items[] = [
                'title' => $batch->title,
                'meta' => 'Kehadiran sudah dicatat. Unggah materi untuk ditinjau HR.',
                'badge' => 'Unggah materi',
                'tone' => 'warning',
                'href' => TrainingBatchResource::getUrl('materials', ['record' => $batch->id]),
            ];
        }

        $socializationBatches = TrainingBatch::query()
            ->whereNull('archived_at')
            ->where('requires_attendance', true)
            ->whereHas('approvedMaterials')
            ->whereHas('assignments', fn ($q) => $q->where('sme_id', $smeId))
            ->whereHas('smeSessions', fn ($q) => $q->where('sme_id', $smeId)->where('status', SmeTrainingSession::ATTENDED))
            ->with(['assignments' => fn ($q) => $q->where('sme_id', $smeId)
                ->whereHas('member', fn ($m) => $m->whereNull('deactivated_at'))
                ->with(['latestAttempt', 'moduleAttempts']), 'modules:id,training_batch_id,title,position'])
            ->orderBy('scheduled_on')->orderBy('id')
            ->lazy(20);

        foreach ($socializationBatches as $batch) {
            $records = TrainingAssignment::briefingRecords($batch->assignments->modelKeys());
            $waiting = $batch->assignments->filter(function (TrainingAssignment $assignment) use ($batch, $records): bool {
                $need = $assignment->briefingRequirement($batch, $records->get($assignment->id, collect()));

                return $need !== null && $need['schedule'] === null && ! $assignment->postTestDeadlinePassed($batch);
            })->count();

            if ($waiting > 0) {
                $items[] = [
                    'title' => $batch->title,
                    'meta' => "{$waiting} peserta menunggu jadwal sesi sosialisasi.",
                    'badge' => 'Sosialisasi',
                    'tone' => 'info',
                    'href' => route('member.briefings', $batch),
                ];
            }
        }

        return $items;
    }

    /**
     * @return list<array{title: string, meta: string, badge: string, tone: string, href: string}>
     */
    private function adminItems(): array
    {
        $items = [];
        $today = TrainingFollowUp::today();
        $rescheduleLimit = (int) config('training.sme_reschedule_limit', 2);

        $escalatedSessions = SmeTrainingSession::query()
            ->where('status', SmeTrainingSession::ABSENT)
            ->where('number', '>', $rescheduleLimit)
            ->whereDoesntHave('nextSession')
            ->whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at'))
            ->with(['sme:id,name', 'trainingBatch:id,title'])
            ->latest('recorded_at')
            ->limit(3)
            ->get();

        foreach ($escalatedSessions as $session) {
            $items[] = [
                'title' => $session->trainingBatch->title,
                'meta' => ($session->sme?->name ?? 'SME').' melewati batas jadwal ulang.',
                'badge' => 'Eskalasi SME',
                'tone' => 'danger',
                'href' => TrainingBatchResource::getUrl('attendance', ['record' => $session->training_batch_id]),
            ];
        }

        $pendingMaterials = TrainingMaterial::query()
            ->where('status', TrainingMaterial::PENDING)
            ->whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at'))
            ->with(['trainingBatch:id,title', 'submitter:id,name'])
            ->oldest('submitted_at')
            ->limit(3)
            ->get();

        foreach ($pendingMaterials as $material) {
            $items[] = [
                'title' => $material->title,
                'meta' => $material->trainingBatch->title.' · diajukan oleh '.($material->submitter?->name ?? 'SME'),
                'badge' => 'Review materi',
                'tone' => 'warning',
                'href' => TrainingBatchResource::getUrl('materials', ['record' => $material->training_batch_id]),
            ];
        }

        $overdueCount = DB::table('behavior_reviews as r')
            ->join('training_assignments as a', 'a.id', '=', 'r.training_assignment_id')
            ->join('training_batches as b', 'b.id', '=', 'a.training_batch_id')
            ->join('users as u', 'u.id', '=', 'a.member_id')
            ->whereNull('a.deleted_at')
            ->whereNull('u.deactivated_at')
            ->whereNull('r.completed_at')
            ->where('r.due_on', '<', $today)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('behavior_reviews as prev')
                    ->whereColumn('prev.training_assignment_id', 'r.training_assignment_id')
                    ->whereRaw('prev.month = r.month - 1')
                    ->whereNull('prev.completed_at');
            })
            ->count();

        if ($overdueCount > 0) {
            $items[] = [
                'title' => "{$overdueCount} evaluasi perilaku terlambat",
                'meta' => 'Buka halaman kepatuhan untuk menindaklanjuti atasan terkait.',
                'badge' => 'Terlambat',
                'tone' => 'danger',
                'href' => route('member.compliance', ['status' => 'Terlambat']),
            ];
        }

        $coachingCount = DB::table('behavior_reviews as r')
            ->join('training_assignments as a', 'a.id', '=', 'r.training_assignment_id')
            ->join('training_batches as b', 'b.id', '=', 'a.training_batch_id')
            ->join('users as u', 'u.id', '=', 'a.member_id')
            ->whereNull('a.deleted_at')
            ->whereNull('u.deactivated_at')
            ->where('r.month', 3)
            ->whereNotNull('r.completed_at')
            ->where('r.rating', '<=', 2)
            ->whereNull('r.coaching_completed_at')
            ->count();

        if ($coachingCount > 0) {
            $items[] = [
                'title' => "{$coachingCount} peserta perlu pembinaan",
                'meta' => 'Penilaian penerapan Bulan 3 masih di bawah standar (≤ 2/5).',
                'badge' => 'Pembinaan',
                'tone' => 'warning',
                'href' => route('member.compliance', ['status' => 'Perlu pembinaan']),
            ];
        }

        $exhaustedBatches = TrainingAssignment::query()
            ->whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at'))
            ->whereHas('member', fn ($q) => $q->whereNull('deactivated_at'))
            ->with(['trainingBatch:id,title,post_test_due_on,post_test_by_module,pass_score', 'trainingBatch.modules:id,training_batch_id,title,position', 'latestAttempt', 'moduleAttempts'])
            ->whereHas('attempts')
            ->get()
            ->filter(fn (TrainingAssignment $assignment): bool => $assignment->attemptsExhausted($assignment->trainingBatch)
                && $assignment->extra_attempts < 10)
            ->groupBy('training_batch_id')
            ->take(2);

        foreach ($exhaustedBatches as $batchId => $group) {
            $batch = $group->first()->trainingBatch;
            $count = $group->count();
            $items[] = [
                'title' => $batch->title,
                'meta' => "{$count} peserta kehabisan jatah post-test. Perpanjang tenggat jika sudah lewat, lalu tambah kesempatan di halaman hasil.",
                'badge' => 'Jatah tes habis',
                'tone' => 'info',
                'href' => TrainingBatchResource::getUrl('results', ['record' => $batchId]),
            ];
        }

        return $items;
    }
}
