<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingBatch;
use App\Models\TrainingQuestion;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TrainingQuestions extends ManageRelatedRecords
{
    protected static string $resource = TrainingBatchResource::class;

    protected static string $relationship = 'questions';

    protected static ?string $breadcrumb = 'Soal post-test';

    public static function canAccess(array $parameters = []): bool
    {
        $batch = $parameters['record'] ?? null;

        return $batch instanceof TrainingBatch && Gate::allows('viewMaterials', $batch);
    }

    public function getTitle(): string
    {
        return 'Soal post-test — '.$this->getRecord()->title;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                if (auth()->user()->role === TrainingRole::Sme) {
                    $isOnlySme = ! $this->getRecord()->assignments()->where('sme_id', '!=', auth()->id())->exists();
                    $query->where(fn (Builder $questions) => $questions->where('authored_by_id', auth()->id())
                        ->when($isOnlySme, fn (Builder $own) => $own->orWhereNull('authored_by_id')));
                }

                return $query;
            })
            ->columns([
                TextColumn::make('trainingModule.title')->label('Modul')
                    ->visible(fn (): bool => $this->getRecord()->post_test_by_module),
                TextColumn::make('position')->label('No.'),
                TextColumn::make('prompt')->label('Pertanyaan')->wrap(),
                TextColumn::make('correct_answer')->label('Kunci jawaban')->wrap()
                    ->state(fn (TrainingQuestion $record): string => $record->choices[$record->correct_index] ?? ''),
            ])
            ->emptyStateHeading('Belum ada soal')
            ->headerActions([
                $this->questionAction('addQuestion', 'Tambah soal'),
                Action::make('modules')->label('Modul')
                    ->url(fn (): string => TrainingBatchResource::getUrl('modules', ['record' => $this->getRecord()])),
            ])
            ->recordActions([
                $this->questionAction('editQuestion', 'Edit soal')
                    ->fillForm(fn (TrainingQuestion $record): array => [
                        'training_module_id' => $record->training_module_id,
                        'prompt' => $record->prompt,
                        'options' => collect($record->choices)
                            ->map(fn (string $text, int $index): array => [
                                'text' => $text,
                                'correct' => $index === $record->correct_index,
                            ])->values()->all(),
                    ]),
            ]);
    }

    private function questionAction(string $name, string $label): Action
    {
        return Action::make($name)
            ->label($label)
            ->authorize(fn (?TrainingQuestion $record): bool => $record === null
                ? Gate::allows('submitMaterials', $this->getRecord())
                : Gate::allows('editQuestion', [$this->getRecord(), $record]))
            ->schema([
                Select::make('training_module_id')->label('Modul')
                    ->visible(fn (): bool => $this->getRecord()->post_test_by_module)
                    ->disabled(fn (?TrainingQuestion $record): bool => $record !== null)
                    ->required(fn (): bool => $this->getRecord()->post_test_by_module)
                    ->options(fn (?TrainingQuestion $record): array => $this->getRecord()->modules()->get()
                        ->filter(fn ($module): bool => $module->id === $record?->training_module_id
                            || Gate::allows('editModule', [$this->getRecord(), $module]))
                        ->pluck('title', 'id')->all())
                    ->rule(fn () => Rule::exists('training_modules', 'id')
                        ->where('training_batch_id', $this->getRecord()->getKey())),
                Textarea::make('prompt')->label('Pertanyaan')->required()->maxLength(2000),
                Repeater::make('options')
                    ->label('Pilihan jawaban')
                    ->addActionLabel('Tambah pilihan')
                    ->defaultItems(3)
                    ->minItems(2)
                    ->schema([
                        TextInput::make('text')->label('Jawaban')->required()->maxLength(500)->distinct(),
                        Toggle::make('correct')->label('Jawaban benar')->default(false),
                    ])
                    ->rules([
                        fn (): Closure => function (string $attribute, mixed $options, Closure $fail): void {
                            if (collect($options)->filter(fn (mixed $option): bool => is_array($option) && (bool) ($option['correct'] ?? false))->count() !== 1) {
                                $fail('Tandai tepat satu pilihan sebagai jawaban benar.');
                            }
                        },
                    ]),
            ])
            ->action(function (array $data, ?TrainingQuestion $record): void {
                $batch = $this->getRecord();

                $options = array_values($data['options']);
                $question = [
                    'prompt' => $data['prompt'],
                    'choices' => array_column($options, 'text'),
                    'correct_index' => collect($options)->search(fn (array $option): bool => (bool) $option['correct']),
                ];

                DB::transaction(function () use ($batch, $record, $question, $data): void {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($batch->getKey());

                    if ($record === null) {
                        $module = $batch->post_test_by_module
                            ? $batch->modules()->findOrFail($data['training_module_id']) : null;
                        Gate::authorize('createQuestion', [$batch, $module]);
                        $batch->questions()->create([
                            ...$question,
                            'authored_by_id' => auth()->id(),
                            'training_module_id' => $module?->id,
                            'position' => $batch->questions()->max('position') + 1,
                        ]);

                        return;
                    }

                    $stored = $batch->questions()->findOrFail($record->getKey());
                    Gate::authorize('editQuestion', [$batch, $stored]);
                    $stored->update([...$question, 'authored_by_id' => $stored->authored_by_id ?? auth()->id()]);
                });

                Notification::make()->success()->title('Soal tersimpan')->send();
            });
    }
}
