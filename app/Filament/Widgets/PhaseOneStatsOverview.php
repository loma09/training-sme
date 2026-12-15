<?php

namespace App\Filament\Widgets;

use App\Enums\TrainingRole;
use App\Models\SmeTrainingSession;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PhaseOneStatsOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $user = auth()->user();

        if ($user?->role === TrainingRole::Sme) {
            $assignedBatches = TrainingBatch::query()
                ->whereHas('assignments', fn ($query) => $query->where('sme_id', $user->id))
                ->count();

            $pendingMaterials = TrainingMaterial::query()
                ->where('submitted_by_id', $user->id)
                ->where('status', TrainingMaterial::PENDING)
                ->count();

            $revisionMaterials = TrainingMaterial::query()
                ->where('submitted_by_id', $user->id)
                ->where('status', TrainingMaterial::REJECTED)
                ->count();

            return [
                Stat::make('Batch ditugaskan', $assignedBatches)
                    ->description('Batch aktif yang Anda dampingi')
                    ->descriptionIcon(Heroicon::OutlinedClipboardDocumentList)
                    ->color('primary'),
                Stat::make('Materi menunggu HR', $pendingMaterials)
                    ->description('Sedang dalam antrean persetujuan')
                    ->descriptionIcon(Heroicon::OutlinedClock)
                    ->color($pendingMaterials > 0 ? 'warning' : 'gray'),
                Stat::make('Materi perlu revisi', $revisionMaterials)
                    ->description($revisionMaterials > 0 ? 'Periksa catatan revisi dari HR' : 'Semua materi aman')
                    ->descriptionIcon($revisionMaterials > 0 ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle)
                    ->color($revisionMaterials > 0 ? 'danger' : 'success'),
            ];
        }

        $totalBatches = TrainingBatch::query()->count();
        $pendingMaterials = TrainingMaterial::query()
            ->where('status', TrainingMaterial::PENDING)
            ->count();

        $rescheduleLimit = (int) config('training.sme_reschedule_limit', 2);
        $escalatedSmeSessions = SmeTrainingSession::query()
            ->where('status', SmeTrainingSession::ABSENT)
            ->where('number', '>', $rescheduleLimit)
            ->whereDoesntHave('nextSession')
            ->count();

        return [
            Stat::make('Total batch training', $totalBatches)
                ->description('Seluruh batch yang terdaftar')
                ->descriptionIcon(Heroicon::OutlinedClipboardDocumentList)
                ->color('primary'),
            Stat::make('Materi menunggu persetujuan', $pendingMaterials)
                ->description($pendingMaterials > 0 ? 'Perlu tinjauan HR Admin' : 'Tidak ada antrean materi')
                ->descriptionIcon($pendingMaterials > 0 ? Heroicon::OutlinedDocumentMagnifyingGlass : Heroicon::OutlinedCheckCircle)
                ->color($pendingMaterials > 0 ? 'warning' : 'success'),
            Stat::make('SME perlu tindak lanjut HR', $escalatedSmeSessions)
                ->description($escalatedSmeSessions > 0 ? 'Melewati batas jadwal ulang' : 'Tidak ada kasus eskalasi')
                ->descriptionIcon($escalatedSmeSessions > 0 ? Heroicon::OutlinedExclamationCircle : Heroicon::OutlinedShieldCheck)
                ->color($escalatedSmeSessions > 0 ? 'danger' : 'success'),
        ];
    }
}
