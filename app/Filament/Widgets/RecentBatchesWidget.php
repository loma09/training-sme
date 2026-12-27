<?php

namespace App\Filament\Widgets;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class RecentBatchesWidget extends TableWidget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $user = auth()->user();
        $isSme = $user?->role === TrainingRole::Sme;

        $assignmentScope = fn (Builder $query): Builder => $query
            ->whereHas('member', fn (Builder $member) => $member->whereNull('deactivated_at'))
            ->when($isSme, fn (Builder $q) => $q->where('sme_id', $user->id));

        return $table
            ->heading('Batch terbaru')
            ->description($isSme ? 'Enam batch terbaru yang sedang Anda dampingi.' : 'Pantauan cepat materi dan kelulusan pada enam batch terbaru.')
            ->query(
                TrainingBatch::query()
                    ->whereNull('archived_at')
                    ->when($isSme, fn (Builder $q) => $q->whereHas('assignments', fn (Builder $a) => $a->where('sme_id', $user->id)))
                    ->with('trainingCategory:id,name')
                    ->withCount([
                        'assignments as active_participants_count' => $assignmentScope,
                        'assignments as passed_participants_count' => fn (Builder $q) => $assignmentScope($q)->withPassedPostTest(),
                        'approvedMaterials as approved_materials_count',
                        'materials as pending_materials_count' => fn (Builder $q) => $q->where('status', TrainingMaterial::PENDING),
                    ])
                    ->orderByDesc('scheduled_on')
                    ->orderByDesc('id')
                    ->limit(6)
            )
            ->paginated(false)
            ->emptyStateHeading('Belum ada batch aktif')
            ->emptyStateDescription('Batch training aktif yang dibuat akan tampil di sini.')
            ->columns([
                TextColumn::make('title')
                    ->label('Nama batch')
                    ->description(fn (TrainingBatch $record): string => $record->trainingCategory?->name ?? 'Tanpa kategori')
                    ->weight('semibold')
                    ->wrap(),
                TextColumn::make('scheduled_on')
                    ->label('Jadwal')
                    ->date('d M Y')->description(fn (TrainingBatch $record): string => $record->isUpcoming() ? 'Terjadwal' : 'Aktif'),
                TextColumn::make('materials_summary')
                    ->label('Materi')
                    ->badge()
                    ->state(function (TrainingBatch $record): string {
                        if ($record->pending_materials_count > 0) {
                            return "{$record->pending_materials_count} menunggu";
                        }

                        return $record->approved_materials_count > 0
                            ? "{$record->approved_materials_count} disetujui"
                            : 'Belum ada';
                    })
                    ->color(function (TrainingBatch $record): string {
                        if ($record->pending_materials_count > 0) {
                            return 'warning';
                        }

                        return $record->approved_materials_count > 0 ? 'success' : 'gray';
                    }),
                TextColumn::make('pass_summary')
                    ->label('Kelulusan')
                    ->badge()
                    ->state(fn (TrainingBatch $record): string => $record->isUpcoming() ? 'Belum dimulai' : "{$record->passed_participants_count} / {$record->active_participants_count} lulus")
                    ->color(function (TrainingBatch $record): string {
                        if ($record->active_participants_count === 0) {
                            return 'gray';
                        }

                        return $record->passed_participants_count >= $record->active_participants_count
                            ? 'success'
                            : ($record->passed_participants_count > 0 ? 'info' : 'gray');
                    }),
            ])
            ->recordActions([
                Action::make('materials')
                    ->label('Materi')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->visible(fn (TrainingBatch $record): bool => Gate::allows('viewMaterials', $record))
                    ->url(fn (TrainingBatch $record): string => TrainingBatchResource::getUrl('materials', ['record' => $record])),
                Action::make('results')
                    ->label('Hasil')
                    ->icon(Heroicon::OutlinedChartBar)
                    ->visible(fn (TrainingBatch $record): bool => Gate::allows('viewParticipantResults', $record))
                    ->url(fn (TrainingBatch $record): string => TrainingBatchResource::getUrl('results', ['record' => $record])),
            ]);
    }
}
