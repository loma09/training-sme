<?php

namespace App\Filament\Resources\TrainingBatchResource\RelationManagers;

use App\Models\TrainingBatch;
use App\Models\TrainingQuestion;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class QuestionsRelationManager extends RelationManager
{
    protected static string $relationship = 'questions';

    protected static ?string $title = 'Soal post-test';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('update', $ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('position')->label('No.'),
                TextColumn::make('prompt')->label('Pertanyaan')->wrap(),
                TextColumn::make('correct_answer')->label('Kunci jawaban')->wrap()
                    ->state(fn (TrainingQuestion $record): string => $record->choices[$record->correct_index] ?? ''),
            ])
            ->emptyStateHeading('Belum ada soal')
            ->headerActions([$this->questionAction('addQuestion', 'Tambah soal')])
            ->recordActions([
                $this->questionAction('editQuestion', 'Edit soal')
                    ->fillForm(fn (TrainingQuestion $record): array => [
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
            ->authorize(fn (): bool => Gate::allows('update', $this->getOwnerRecord()))
            ->schema([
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
                $batch = $this->getOwnerRecord();
                Gate::authorize('update', $batch);

                $options = array_values($data['options']);
                $question = [
                    'prompt' => $data['prompt'],
                    'choices' => array_column($options, 'text'),
                    'correct_index' => collect($options)->search(fn (array $option): bool => (bool) $option['correct']),
                ];

                DB::transaction(function () use ($batch, $record, $question): void {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($batch->getKey());

                    if ($record === null) {
                        $batch->questions()->create([
                            ...$question,
                            'position' => $batch->questions()->max('position') + 1,
                        ]);

                        return;
                    }

                    $batch->questions()->findOrFail($record->getKey())->update($question);
                });

                Notification::make()->success()->title('Soal tersimpan')->send();
            });
    }
}
