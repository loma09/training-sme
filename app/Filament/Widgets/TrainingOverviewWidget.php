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
use Illuminate\Support\Facades\Gate;

class TrainingOverviewWidget extends Widget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.training-overview';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = auth()->user();
        $isSme = $user?->role === TrainingRole::Sme;
        $batchesUrl = TrainingBatchResource::getUrl('index');
        $complianceUrl = route('member.compliance');

        $today = TrainingFollowUp::today();
        $batches = TrainingBatch::whereNull('archived_at')
            ->when($isSme, fn ($q) => $q->whereHas('assignments', fn ($a) => $a->where('sme_id', $user->id)));
        $activeBatches = (clone $batches)->where('scheduled_on', '<=', $today)->count();
        $scheduled = (clone $batches)->where('scheduled_on', '>', $today)->count();

        if ($isSme) {
            $pendingMaterials = TrainingMaterial::query()
                ->where('submitted_by_id', $user->id)
                ->where('status', TrainingMaterial::PENDING)
                ->whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at'))
                ->count();

            $revisionMaterials = TrainingMaterial::query()
                ->where('submitted_by_id', $user->id)
                ->where('status', TrainingMaterial::REJECTED)
                ->whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at'))
                ->count();

            $assignmentsBase = TrainingAssignment::query()
                ->where('sme_id', $user->id)
                ->whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at')->where('scheduled_on', '<=', $today))
                ->whereHas('member', fn ($q) => $q->whereNull('deactivated_at'));

            $totalParticipants = (clone $assignmentsBase)->count();
            $passedParticipants = (clone $assignmentsBase)->withPassedPostTest()->count();
            $passRate = $totalParticipants > 0 ? (int) round(($passedParticipants / $totalParticipants) * 100) : 0;

            $summary = match (true) {
                $revisionMaterials > 0 => "Ada {$revisionMaterials} materi perlu revisi dari HR. Periksa catatan sebelum menjadwalkan sosialisasi.",
                $pendingMaterials > 0 => "{$pendingMaterials} materi sedang menunggu persetujuan HR.",
                $activeBatches === 0 => 'Belum ada batch aktif yang ditugaskan kepada Anda.',
                default => 'Seluruh materi binaan Anda berjalan lancar tanpa catatan revisi.',
            };

            return [
                'headline' => 'Ringkasan pendampingan Anda',
                'summary' => $summary,
                'actions' => [
                    ['label' => 'Kelola batch', 'href' => $batchesUrl, 'primary' => true],
                    ['label' => 'Kepatuhan & evaluasi', 'href' => $complianceUrl, 'primary' => false],
                ],
                'metrics' => [
                    [
                        'label' => 'Batch aktif',
                        'value' => (string) $activeBatches,
                        'detail' => "{$totalParticipants} peserta binaan · {$scheduled} batch terjadwal",
                        'tone' => 'neutral',
                        'href' => $batchesUrl,
                    ],
                    [
                        'label' => 'Materi menunggu HR',
                        'value' => (string) $pendingMaterials,
                        'detail' => $pendingMaterials > 0 ? 'Dalam antrean tinjauan' : 'Tidak ada antrean',
                        'tone' => $pendingMaterials > 0 ? 'warning' : 'neutral',
                        'href' => $batchesUrl,
                    ],
                    [
                        'label' => 'Perlu revisi',
                        'value' => (string) $revisionMaterials,
                        'detail' => $revisionMaterials > 0 ? 'Buka catatan revisi HR' : 'Semua materi aman',
                        'tone' => $revisionMaterials > 0 ? 'danger' : 'success',
                        'href' => $batchesUrl,
                    ],
                    [
                        'label' => 'Kelulusan binaan',
                        'value' => "{$passRate}%",
                        'detail' => "{$passedParticipants} dari {$totalParticipants} peserta lulus",
                        'tone' => $passRate >= 80 && $totalParticipants > 0 ? 'success' : 'neutral',
                        'href' => $complianceUrl,
                    ],
                ],
            ];
        }

        $pendingMaterials = TrainingMaterial::query()
            ->where('status', TrainingMaterial::PENDING)
            ->whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at'))
            ->count();

        $rescheduleLimit = (int) config('training.sme_reschedule_limit', 2);
        $escalatedSme = SmeTrainingSession::query()
            ->where('status', SmeTrainingSession::ABSENT)
            ->where('number', '>', $rescheduleLimit)
            ->whereDoesntHave('nextSession')
            ->whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at'))
            ->count();

        $overdueReviews = DB::table('behavior_reviews as r')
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

        $assignmentsBase = TrainingAssignment::query()
            ->whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at')->where('scheduled_on', '<=', $today))
            ->whereHas('member', fn ($q) => $q->whereNull('deactivated_at'));

        $totalParticipants = (clone $assignmentsBase)->count();
        $passedParticipants = (clone $assignmentsBase)->withPassedPostTest()->count();
        $passRate = $totalParticipants > 0 ? (int) round(($passedParticipants / $totalParticipants) * 100) : 0;

        $summary = match (true) {
            $escalatedSme > 0 => "{$escalatedSme} jadwal SME melewati batas jadwal ulang dan memerlukan tindak lanjut HR.",
            $overdueReviews > 0 => "{$overdueReviews} evaluasi perilaku 3 bulan melewati jatuh tempo dan perlu perhatian.",
            $pendingMaterials > 0 => "{$pendingMaterials} materi dari SME sedang menunggu persetujuan HR.",
            $activeBatches === 0 && $scheduled > 0 => "Ada {$scheduled} batch yang belum dimulai.",
            $activeBatches === 0 => 'Belum ada batch training aktif. Buat batch pertama untuk memulai.',
            default => 'Seluruh antrean persetujuan materi dan evaluasi berjalan sesuai jadwal.',
        };

        $actions = [];
        if (Gate::allows('create', TrainingBatch::class)) {
            $actions[] = ['label' => 'Buat batch baru', 'href' => TrainingBatchResource::getUrl('create'), 'primary' => true];
        } else {
            $actions[] = ['label' => 'Lihat batch training', 'href' => $batchesUrl, 'primary' => true];
        }
        $actions[] = ['label' => 'Kepatuhan & evaluasi', 'href' => $complianceUrl, 'primary' => false];

        return [
            'headline' => 'Ringkasan operasional training',
            'summary' => $summary,
            'actions' => $actions,
            'metrics' => [
                [
                    'label' => 'Batch aktif',
                    'value' => (string) $activeBatches,
                    'detail' => "{$totalParticipants} penugasan · {$scheduled} batch terjadwal",
                    'tone' => 'neutral',
                    'href' => $batchesUrl,
                ],
                [
                    'label' => 'Materi menunggu',
                    'value' => (string) $pendingMaterials,
                    'detail' => $pendingMaterials > 0 ? 'Menunggu tinjauan HR' : 'Tidak ada antrean',
                    'tone' => $pendingMaterials > 0 ? 'warning' : 'success',
                    'href' => $batchesUrl,
                ],
                [
                    'label' => 'Evaluasi terlambat',
                    'value' => (string) $overdueReviews,
                    'detail' => $escalatedSme > 0 ? "+ {$escalatedSme} eskalasi SME" : ($overdueReviews > 0 ? 'Lewat jatuh tempo WIB' : 'Semua tepat waktu'),
                    'tone' => ($overdueReviews > 0 || $escalatedSme > 0) ? 'danger' : 'success',
                    'href' => $complianceUrl.'?status=Terlambat',
                ],
                [
                    'label' => 'Kelulusan post-test',
                    'value' => "{$passRate}%",
                    'detail' => "{$passedParticipants} dari {$totalParticipants} peserta lulus",
                    'tone' => $passRate >= 80 && $totalParticipants > 0 ? 'success' : 'neutral',
                    'href' => $complianceUrl,
                ],
            ],
        ];
    }
}
