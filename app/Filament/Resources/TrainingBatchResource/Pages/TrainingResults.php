<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingAssignment;
use App\Models\TrainingBatch;
use App\Services\TrainingFollowUp;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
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

        return $batch instanceof TrainingBatch && Gate::allows('viewParticipantResults', $batch);
    }

    public function getTitle(): string
    {
        return 'Hasil post-test — '.$this->getRecord()->title;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->when(auth()->user()->role === TrainingRole::Sme, fn (Builder $query): Builder => $query->where('sme_id', auth()->id()))
                ->with(['member', 'sme', 'latestAttempt', 'moduleAttempts'])->withCount('attempts'))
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
                TextColumn::make('latestAttempt.score')->label('Nilai terakhir')->placeholder('—')
                    ->visible(fn (): bool => ! $this->getRecord()->post_test_by_module),
                TextColumn::make('module_results')->label('Hasil per modul')
                    ->visible(fn (): bool => $this->getRecord()->post_test_by_module)
                    ->state(fn (TrainingAssignment $record): array => $record->moduleResults($this->getRecord())
                        ->map(fn (array $module): string => $module['name'].': '.($module['score'] === null
                            ? 'Belum tes' : $module['score'].'/100'))->values()->all())
                    ->listWithLineBreaks()->limitList(3)->expandableLimitedList()->placeholder('Belum ada modul'),
                TextColumn::make('attempts_count')->label('Percobaan')->sortable()
                    ->description(fn (TrainingAssignment $record): ?string => $record->extra_attempts > 0 ? "+{$record->extra_attempts} tambahan HR" : null),
                TextColumn::make('last_test_at')->label('Tes terakhir')
                    ->state(fn (TrainingAssignment $record) => $this->getRecord()->post_test_by_module
                        ? $record->moduleAttempts->first()?->created_at : $record->latestAttempt?->created_at)
                    ->dateTime('d M Y, H:i')->timezone('Asia/Jakarta')->placeholder('—'),
            ])
            ->recordActions([$this->grantExtraAttemptAction(), $this->extendDeadlineAction(), $this->attemptHistoryAction()])
            ->filters([
                SelectFilter::make('test_status')
                    ->label('Status post-test')
                    ->options(self::STATUSES)
                    ->query(fn (Builder $query, array $data): Builder => $query->withTestStatus($data['value'] ?? null)),
            ]);
    }

    private function attemptHistoryAction(): Action
    {
        return Action::make('savedQuestions')
            ->label('Versi soal')
            ->authorize(fn (): bool => Gate::allows('viewResults', $this->getRecord()) && Gate::allows('viewQuestions', $this->getRecord()))
            ->visible(fn (TrainingAssignment $record): bool => $record->attempts_count > 0)
            ->modalHeading('Soal dan jawaban saat tes dikirim')
            ->modalSubmitAction(false)
            ->schema([
                TextEntry::make('attempts')->hiddenLabel()->listWithLineBreaks()
                    ->state(function (TrainingAssignment $record): array {
                        Gate::authorize('viewResults', $this->getRecord());
                        Gate::authorize('viewQuestions', $this->getRecord());
                        $modules = $this->getRecord()->modules->keyBy('id');

                        return $record->attempts()->latest('number')->get()->flatMap(function ($attempt) use ($modules): array {
                            $title = $modules->get($attempt->training_module_id)?->title ?? 'Post-test akhir';
                            $lines = ["{$title} · Kiriman {$attempt->number} · Nilai {$attempt->score}/100"];
                            foreach ($attempt->question_snapshot ?? [] as $question) {
                                $selected = $attempt->answers[$question['id']] ?? null;
                                $answer = $selected === null ? '—' : ($question['choices'][$selected] ?? '—');
                                $correct = $question['choices'][$question['correct_index']] ?? '—';
                                $lines[] = "{$question['prompt']} | Jawaban peserta {$answer} | Kunci {$correct}";
                            }

                            return $attempt->question_snapshot ? $lines : [...$lines, 'Versi soal belum tersimpan untuk hasil lama.'];
                        })->all();
                    }),
            ]);
    }

    private function grantExtraAttemptAction(): Action
    {
        return Action::make('grantExtraAttempt')
            ->label('Tambah kesempatan tes')
            ->color('warning')
            ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
            ->visible(fn (TrainingAssignment $record): bool => $record->canGrantExtraAttempt($this->getRecord()))
            ->schema([
                Textarea::make('extra_attempt_reason')
                    ->label('Alasan penambahan kesempatan')
                    ->required()
                    ->maxLength(1000)
                    ->helperText('Peserta mendapat satu kesempatan tambahan hanya untuk tes yang sedang terkunci. Jika batch mewajibkan sosialisasi, peserta perlu dijadwalkan hadir ulang terlebih dahulu.'),
            ])
            ->action(function (array $data, TrainingAssignment $record): void {
                Gate::authorize('update', $this->getRecord());

                DB::transaction(function () use ($data, $record): void {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($this->getRecord()->id);
                    Gate::authorize('update', $batch);
                    $assignment = $batch->assignments()->with(['member', 'latestAttempt', 'moduleAttempts'])->lockForUpdate()->findOrFail($record->id);
                    $assignment->grantExtraAttempt($batch, $data['extra_attempt_reason']);

                    DB::afterCommit(function () use ($assignment, $batch): void {
                        $extraNote = $batch->requires_attendance
                            ? ' Ikuti sesi sosialisasi ulang dari SME sebelum mengerjakan tes.'
                            : '';
                        TrainingFollowUp::notice(
                            $assignment->member,
                            'Kesempatan post-test tambahan',
                            "HR memberikan 1 kesempatan post-test tambahan untuk {$batch->title}.{$extraNote} ".route('member.materials', $batch),
                            route('member.materials', $batch, absolute: false),
                        );
                    });
                });

                Notification::make()->success()->title('Kesempatan post-test tambahan diberikan')->send();
            });
    }

    private function extendDeadlineAction(): Action
    {
        return Action::make('extendDeadline')
            ->label('Perpanjang tenggat')
            ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
            ->visible(fn (TrainingAssignment $record): bool => $record->canExtendPostTest($this->getRecord()))
            ->schema([
                DatePicker::make('post_test_extended_until')
                    ->label('Tenggat baru')
                    ->required()
                    ->minDate(fn (TrainingAssignment $record): string => max(
                        today(TrainingBatch::POST_TEST_TIMEZONE)->toDateString(),
                        $record->postTestDueOn($this->getRecord())?->addDay()->toDateString() ?? '',
                    ))
                    ->helperText('Berlaku hingga akhir tanggal ini (WIB). Jika jatah tes habis, pilih Tambah kesempatan tes setelah memperpanjang tenggat.'),
                Textarea::make('post_test_extension_reason')->label('Alasan')->required()->maxLength(1000),
            ])
            ->action(function (array $data, TrainingAssignment $record): void {
                Gate::authorize('update', $this->getRecord());

                DB::transaction(function () use ($data, $record): void {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($this->getRecord()->id);
                    Gate::authorize('update', $batch);
                    $assignment = $batch->assignments()->lockForUpdate()->findOrFail($record->id);
                    $currentDate = $assignment->postTestDueOn($batch);
                    if (! $assignment->canExtendPostTest($batch)) {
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
