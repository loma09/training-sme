<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingAssignment;
use App\Models\TrainingAttempt;
use App\Models\TrainingBatch;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TrainingResults extends ManageRelatedRecords
{
    protected static string $resource = TrainingBatchResource::class;

    protected static string $relationship = 'assignments';

    protected static ?string $breadcrumb = 'Hasil post-test';

    private const STATUSES = [
        'untaken' => 'Belum tes',
        'failed' => 'Belum lulus',
        'passed' => 'Lulus',
        'overdue' => 'Terlambat',
    ];

    public static function canAccess(array $parameters = []): bool
    {
        $batch = $parameters['record'] ?? null;

        return $batch instanceof TrainingBatch && Gate::allows('viewResults', $batch);
    }

    public function getTitle(): string
    {
        return 'Hasil post-test — '.$this->getRecord()->title;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['member', 'sme', 'latestAttempt'])->withCount('attempts'))
            ->defaultSort('member_id')
            ->emptyStateHeading('Belum ada peserta')
            ->columns([
                TextColumn::make('member.name')->label('Peserta')->description(fn (TrainingAssignment $record): string => $record->member->email)->searchable(),
                TextColumn::make('sme.name')->label('SME pendamping')->searchable(),
                TextColumn::make('test_status')
                    ->label('Status')
                    ->state(fn (TrainingAssignment $record): string => $record->postTestStatus($this->getRecord()))
                    ->formatStateUsing(fn (string $state): string => self::STATUSES[$state])
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'passed' => 'success',
                        'failed' => 'warning',
                        'overdue' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('post_test_due_on')
                    ->label('Tenggat post-test')
                    ->state(fn (TrainingAssignment $record): ?string => $record->postTestDueOn($this->getRecord())?->locale('id')->translatedFormat('j M Y'))
                    ->placeholder('Tidak ada tenggat'),
                TextColumn::make('latestAttempt.score')->label('Nilai terakhir')->placeholder('—'),
                TextColumn::make('attempts_count')->label('Percobaan')->sortable(),
                TextColumn::make('latestAttempt.created_at')->label('Tes terakhir')->dateTime('d M Y, H:i')->timezone('Asia/Jakarta')->placeholder('—'),
            ])
            ->recordActions([$this->extendDeadlineAction()])
            ->filters([
                SelectFilter::make('test_status')
                    ->label('Status post-test')
                    ->options(self::STATUSES)
                    ->query(fn (Builder $query, array $data): Builder => $query->withTestStatus($data['value'] ?? null)),
            ]);
    }

    private function extendDeadlineAction(): Action
    {
        return Action::make('extendDeadline')
            ->label('Perpanjang tenggat')
            ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
            ->visible(fn (TrainingAssignment $record): bool => $this->getRecord()->post_test_due_on !== null
                && ($record->latestAttempt?->score ?? 0) < TrainingAttempt::PASS_SCORE
                && $record->attempts_count < TrainingAttempt::ATTEMPT_LIMIT)
            ->schema([
                DatePicker::make('post_test_extended_until')
                    ->label('Tenggat baru')
                    ->required()
                    ->minDate(fn (TrainingAssignment $record): string => max(
                        today(TrainingBatch::POST_TEST_TIMEZONE)->toDateString(),
                        $record->postTestDueOn($this->getRecord())?->addDay()->toDateString() ?? '',
                    ))
                    ->helperText('Berlaku hingga akhir tanggal ini (WIB).'),
                Textarea::make('post_test_extension_reason')->label('Alasan')->required()->maxLength(1000),
            ])
            ->action(function (array $data, TrainingAssignment $record): void {
                Gate::authorize('update', $this->getRecord());

                DB::transaction(function () use ($data, $record): void {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($this->getRecord()->id);
                    $assignment = $batch->assignments()->lockForUpdate()->findOrFail($record->id);
                    $currentDate = $assignment->postTestDueOn($batch);
                    $latest = $assignment->latestAttempt()->first();

                    if ($currentDate === null || ($latest && ($latest->score >= TrainingAttempt::PASS_SCORE
                        || $latest->number >= TrainingAttempt::ATTEMPT_LIMIT))) {
                        throw ValidationException::withMessages([
                            'post_test_extended_until' => 'Tenggat untuk peserta ini tidak dapat diperpanjang.',
                        ]);
                    }

                    if ($data['post_test_extended_until'] <= $currentDate->toDateString()
                        || $data['post_test_extended_until'] < today(TrainingBatch::POST_TEST_TIMEZONE)->toDateString()) {
                        throw ValidationException::withMessages([
                            'post_test_extended_until' => 'Pilih tanggal setelah tenggat sekarang dan tidak sebelum hari ini.',
                        ]);
                    }

                    $assignment->post_test_extended_until = $data['post_test_extended_until'];
                    $assignment->post_test_extension_reason = trim($data['post_test_extension_reason']);
                    $assignment->save();
                });

                Notification::make()->success()->title('Tenggat peserta diperpanjang')->send();
            });
    }
}
