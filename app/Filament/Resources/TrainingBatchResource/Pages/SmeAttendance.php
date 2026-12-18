<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource;
use App\Models\SmeTrainingSession;
use App\Models\TrainingBatch;
use App\Notifications\SmeRescheduledNotification;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

class SmeAttendance extends ManageRelatedRecords
{
    protected static string $resource = TrainingBatchResource::class;

    protected static string $relationship = 'smeSessions';

    protected static ?string $breadcrumb = 'Kehadiran SME';

    private const OUTCOMES = [
        SmeTrainingSession::ATTENDED => 'Hadir',
        SmeTrainingSession::ABSENT => 'Tidak hadir',
    ];

    public static function canAccess(array $parameters = []): bool
    {
        $batch = $parameters['record'] ?? null;

        return $batch instanceof TrainingBatch && Gate::allows('viewSmeAttendance', $batch);
    }

    public function getTitle(): string
    {
        return 'Kehadiran SME — '.$this->getRecord()->title;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportAttendance')->label('Ekspor Excel')
                ->authorize(fn (): bool => Gate::allows('viewResults', $this->getRecord()))
                ->url(fn (): string => route('admin.attendance.export', $this->getRecord())),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(function (Builder $query): Builder {
            $query->with(['sme', 'recordedBy', 'nextSession']);

            return auth()->user()->role === TrainingRole::Sme ? $query->where('sme_id', auth()->id()) : $query;
        })
            ->defaultSort('number')
            ->emptyStateHeading('Belum ada jadwal SME')
            ->columns([
                TextColumn::make('sme.name')->label('SME')->searchable(),
                TextColumn::make('number')->label('Percobaan'),
                TextColumn::make('scheduled_on')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('status')->label('Kehadiran')->badge()
                    ->formatStateUsing(function (string $state, SmeTrainingSession $record): string {
                        if ($state === SmeTrainingSession::ABSENT && $record->nextSession === null
                            && $record->number > (int) config('training.sme_reschedule_limit')) {
                            return 'Perlu tindak lanjut HR';
                        }

                        return self::OUTCOMES[$state] ?? 'Terjadwal';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        SmeTrainingSession::ATTENDED => 'success',
                        SmeTrainingSession::ABSENT => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('reason')->label('Alasan')->placeholder('—')->wrap(),
                TextColumn::make('recordedBy.name')->label('Dicatat oleh')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('recordAttendance')->label('Catat kehadiran')
                    ->authorize(fn (SmeTrainingSession $record): bool => $this->canRecord($this->getRecord(), $record))
                    ->schema([
                        Select::make('status')->label('Kehadiran')->options(self::OUTCOMES)->required()->live(),
                        Textarea::make('reason')->label('Alasan')->maxLength(1000)
                            ->visible(fn (Get $get): bool => $get('status') === SmeTrainingSession::ABSENT)
                            ->required(fn (Get $get): bool => $get('status') === SmeTrainingSession::ABSENT),
                    ])
                    ->action(function (SmeTrainingSession $record, array $data, Action $action): void {
                        $recorded = DB::transaction(function () use ($record, $data): bool {
                            $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($this->getRecord()->id);
                            $session = $batch->smeSessions()->findOrFail($record->id);

                            if (! $this->canRecord($batch, $session)) {
                                return false;
                            }

                            $session->update([
                                'status' => $data['status'],
                                'reason' => $data['reason'] ?? null,
                                'recorded_by_id' => auth()->id(),
                                'recorded_at' => now(),
                            ]);

                            return true;
                        });

                        if (! $recorded) {
                            Notification::make()->warning()->title('Kehadiran sudah berubah. Muat ulang jadwal.')->send();
                            $action->halt();
                        }

                        Notification::make()->success()->title('Kehadiran dicatat')->send();
                    }),
                Action::make('correctAttendance')->label('Koreksi kehadiran')
                    ->authorize(fn (SmeTrainingSession $record): bool => $this->canCorrect($this->getRecord(), $record))
                    ->schema([
                        Select::make('status')->label('Kehadiran yang benar')->options(self::OUTCOMES)->required(),
                        Textarea::make('reason')->label('Alasan koreksi')->required()->maxLength(1000),
                    ])
                    ->action(function (SmeTrainingSession $record, array $data, Action $action): void {
                        $message = DB::transaction(function () use ($record, $data): ?string {
                            $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($this->getRecord()->id);
                            $session = $batch->smeSessions()->with('nextSession')->findOrFail($record->id);

                            if (! $this->canCorrect($batch, $session)) {
                                return 'Jadwal sudah berubah. Muat ulang jadwal.';
                            }

                            if ($session->status === $data['status']) {
                                return 'Kehadiran sudah sama dengan pilihan koreksi.';
                            }

                            if ($data['status'] === SmeTrainingSession::ABSENT
                                && $batch->materials()->where('submitted_by_id', $session->sme_id)->exists()) {
                                return 'SME sudah mengajukan materi, kehadiran tidak bisa diubah menjadi tidak hadir.';
                            }

                            $session->update([
                                'status' => $data['status'],
                                'reason' => $data['reason'],
                                'recorded_by_id' => auth()->id(),
                                'recorded_at' => now(),
                            ]);

                            return null;
                        });

                        if ($message !== null) {
                            Notification::make()->warning()->title($message)->send();
                            $action->halt();
                        }

                        Notification::make()->success()->title('Kehadiran dikoreksi dan tercatat di audit')->send();
                    }),
                Action::make('reschedule')->label('Jadwalkan ulang')
                    ->authorize(fn (SmeTrainingSession $record): bool => $this->canReschedule($this->getRecord(), $record))
                    ->schema([
                        DatePicker::make('scheduled_on')->label('Tanggal baru')
                            ->minDate(fn (SmeTrainingSession $record) => $record->scheduled_on->copy()->addDay()->max(today(TrainingBatch::POST_TEST_TIMEZONE)))
                            ->required(),
                    ])
                    ->action(function (SmeTrainingSession $record, array $data, Action $action): void {
                        $nextSession = DB::transaction(function () use ($record, $data): ?SmeTrainingSession {
                            $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($this->getRecord()->id);
                            $session = $batch->smeSessions()->findOrFail($record->id);

                            if (! $this->canReschedule($batch, $session)) {
                                return null;
                            }

                            return $batch->smeSessions()->create([
                                'sme_id' => $session->sme_id,
                                'previous_session_id' => $session->id,
                                'number' => $session->number + 1,
                                'scheduled_on' => $data['scheduled_on'],
                                'status' => SmeTrainingSession::SCHEDULED,
                            ]);
                        });

                        if ($nextSession === null) {
                            Notification::make()->warning()->title('Jadwal sudah berubah. Muat ulang jadwal.')->send();
                            $action->halt();
                        }

                        try {
                            $nextSession->sme?->notify(new SmeRescheduledNotification($this->getRecord(), $nextSession));
                        } catch (Throwable $exception) {
                            report($exception);
                        }

                        Notification::make()->success()->title('Jadwal baru tersimpan')->send();
                    }),
            ]);
    }

    private function canRecord(TrainingBatch $batch, SmeTrainingSession $session): bool
    {
        return Gate::allows('update', $batch)
            && $session->status === SmeTrainingSession::SCHEDULED
            && $session->scheduled_on->toDateString() <= today(TrainingBatch::POST_TEST_TIMEZONE)->toDateString()
            && $batch->assignments()->where('sme_id', $session->sme_id)->exists();
    }

    private function canCorrect(TrainingBatch $batch, SmeTrainingSession $session): bool
    {
        return Gate::allows('update', $batch)
            && $session->status !== SmeTrainingSession::SCHEDULED
            && $session->nextSession === null
            && $batch->assignments()->where('sme_id', $session->sme_id)->exists();
    }

    private function canReschedule(TrainingBatch $batch, SmeTrainingSession $session): bool
    {
        $limit = config('training.sme_reschedule_limit');

        return Gate::allows('update', $batch)
            && ($limit === null || $session->number <= (int) $limit)
            && $session->status === SmeTrainingSession::ABSENT
            && $session->nextSession === null
            && $batch->assignments()->where('sme_id', $session->sme_id)->exists();
    }
}
