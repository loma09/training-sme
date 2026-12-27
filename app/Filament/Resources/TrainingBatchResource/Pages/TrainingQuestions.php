<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Enums\TrainingRole;
use App\Filament\Actions\RemoveTrainingContent;
use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingBatch;
use App\Models\TrainingQuestion;
use App\Services\TrainingQuestionPdfImport;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class TrainingQuestions extends ManageRelatedRecords
{
    protected static string $resource = TrainingBatchResource::class;

    protected static string $relationship = 'questions';

    protected static ?string $breadcrumb = 'Soal post-test';

    public static function canAccess(array $parameters = []): bool
    {
        $batch = $parameters['record'] ?? null;

        return $batch instanceof TrainingBatch && Gate::allows('viewQuestions', $batch);
    }

    public function getTitle(): string
    {
        return 'Soal post-test — '.$this->getRecord()->title;
    }

    public function getSubheading(): ?string
    {
        return $this->getRecord()->post_test_by_module
            ? 'Setiap modul memiliki satu post-test.'
            : 'Batch ini masih memakai satu post-test akhir.';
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
                $this->enableModuleTestsAction(),
                $this->questionAction('addQuestion', 'Tambah soal'),
                $this->importPdfAction(),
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
                RemoveTrainingContent::make($this->getRecord(), 'questions', 'Hapus soal'),
            ]);
    }

    private function enableModuleTestsAction(): Action
    {
        return Action::make('enableModuleTests')
            ->label('Aktifkan tes per modul')
            ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
            ->visible(fn (): bool => ! $this->getRecord()->post_test_by_module
                && $this->getRecord()->modules()->exists()
                && ! $this->getRecord()->assignments()->withTrashed()->whereHas('attempts')->exists())
            ->modalDescription('Batch akan dinyatakan lulus setelah peserta lulus semua modul.')
            ->schema([
                Select::make('training_module_id')->label('Pindahkan soal yang sudah ada ke modul')
                    ->visible(fn (): bool => $this->getRecord()->questions()->exists())
                    ->required(fn (): bool => $this->getRecord()->questions()->exists())
                    ->options(fn (): array => $this->getRecord()->modules()->pluck('title', 'id')->all()),
            ])
            ->action(function (array $data, Action $action): void {
                $batch = $this->getRecord();
                Gate::authorize('update', $batch);

                try {
                    $batch->enableModulePostTests(isset($data['training_module_id']) ? (int) $data['training_module_id'] : null);
                } catch (ValidationException $exception) {
                    Notification::make()->warning()->title($exception->validator->errors()->first())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Post-test per modul diaktifkan')->send();
            });
    }

    private function importPdfAction(): Action
    {
        return Action::make('importPdf')
            ->label('Impor dari PDF')
            ->outlined()
            ->authorize(fn (): bool => Gate::allows('submitMaterials', $this->getRecord()))
            ->modalDescription('Unggah PDF berisi soal pilihan ganda, lalu periksa soal sebelum menyimpannya ke post-test.')
            ->modalSubmitActionLabel('Simpan soal')
            ->modifyWizardUsing(fn (Wizard $wizard): Wizard => $wizard->key('pdf-import')
                ->nextAction(fn (Action $action): Action => $action->label('Baca PDF')))
            ->steps([
                Step::make('Unggah PDF')
                    ->schema([
                        FileUpload::make('pdf')
                            ->label('File soal')
                            ->acceptedFileTypes(['application/pdf'])
                            ->maxSize(5120)
                            ->storeFiles(false)
                            ->dehydrated(false)
                            ->previewable(false)
                            ->required()
                            ->helperText('Maksimal 5 MB, 50 halaman dan 50 soal. Gunakan PDF dengan teks yang bisa disalin. Tulis nomor soal (1., 2.) dan pilihan (A., B., dst.) pada baris terpisah. Jika ada kunci, tulis “Jawaban: B” di bawah soal atau “Kunci Jawaban” di akhir PDF dengan daftar seperti “1. B”.'),
                    ])
                    ->afterValidation(function (Get $get, Set $set): void {
                        Gate::authorize('submitMaterials', $this->getRecord());

                        $file = collect($get('pdf'))->first();
                        if (! $file instanceof TemporaryUploadedFile || $file->getMimeType() !== 'application/pdf' || $file->getSize() > 5 * 1024 * 1024) {
                            Notification::make()->warning()->title('Pilih file PDF dengan ukuran maksimal 5 MB.')->send();

                            throw new Halt;
                        }

                        try {
                            $drafts = app(TrainingQuestionPdfImport::class)->extract($file->getRealPath());
                        } catch (InvalidArgumentException $exception) {
                            Notification::make()->warning()->title($exception->getMessage())->send();

                            throw new Halt;
                        }

                        $draftState = [];
                        foreach ($drafts as $draft) {
                            $options = [];
                            foreach ($draft['options'] as $option) {
                                $options[(string) Str::uuid()] = $option;
                            }
                            $draftState[(string) Str::uuid()] = [...$draft, 'options' => $options];
                        }
                        $set('drafts', $draftState);
                    }),
                Step::make('Periksa soal')
                    ->schema([
                        $this->moduleSelect()
                            ->label('Modul tujuan')
                            ->helperText('Semua soal dari impor ini masuk ke post-test modul yang dipilih.'),
                        Repeater::make('drafts')
                            ->label('Soal dari PDF')
                            ->helperText('Periksa kunci dari PDF dan tandai satu jawaban benar untuk setiap soal.')
                            ->schema($this->questionFields())
                            ->itemLabel(fn (array $state): string => Str::limit($state['prompt'] ?? 'Soal', 80))
                            ->collapsible()
                            ->reorderable(false)
                            ->addable(false)
                            ->defaultItems(0)
                            ->required()
                            ->minItems(1)
                            ->maxItems(50),
                    ]),
            ])
            ->action(function (array $data): void {
                DB::transaction(function () use ($data): void {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($this->getRecord()->getKey());
                    $module = $batch->post_test_by_module
                        ? $batch->modules()->findOrFail($data['training_module_id'] ?? null) : null;
                    Gate::authorize('createQuestion', [$batch, $module]);

                    $position = (int) $batch->questions()->max('position');
                    foreach ($data['drafts'] as $draft) {
                        $batch->questions()->create([
                            ...$this->questionAttributes($draft),
                            'authored_by_id' => auth()->id(),
                            'training_module_id' => $module?->id,
                            'position' => ++$position,
                        ]);
                    }
                });

                Notification::make()->success()->title(count($data['drafts']).' soal tersimpan')->send();
            });
    }

    private function moduleSelect(): Select
    {
        return Select::make('training_module_id')->label('Modul')
            ->default(fn () => $this->defaultTableAction === 'addQuestion' ? $this->defaultTableActionArguments['module'] ?? null : null)
            ->visible(fn (): bool => $this->getRecord()->post_test_by_module)
            ->disabled(fn (?TrainingQuestion $record): bool => $record !== null)
            ->required(fn (): bool => $this->getRecord()->post_test_by_module)
            ->options(fn (?TrainingQuestion $record): array => $this->getRecord()->modules()->get()
                ->filter(fn ($module): bool => $module->id === $record?->training_module_id
                    || Gate::allows('editModule', [$this->getRecord(), $module]))
                ->pluck('title', 'id')->all())
            ->rule(fn () => Rule::exists('training_modules', 'id')
                ->where('training_batch_id', $this->getRecord()->getKey()));
    }

    private function questionFields(): array
    {
        return [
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
        ];
    }

    private function questionAttributes(array $data): array
    {
        $options = array_values($data['options']);

        return [
            'prompt' => $data['prompt'],
            'choices' => array_column($options, 'text'),
            'correct_index' => collect($options)->search(fn (array $option): bool => (bool) $option['correct']),
        ];
    }

    private function questionAction(string $name, string $label): Action
    {
        return Action::make($name)
            ->label($label)
            ->authorize(fn (?TrainingQuestion $record): bool => $record === null
                ? Gate::allows('submitMaterials', $this->getRecord())
                : Gate::allows('editQuestion', [$this->getRecord(), $record]))
            ->schema([
                $this->moduleSelect(),
                ...$this->questionFields(),
            ])
            ->action(function (array $data, ?TrainingQuestion $record): void {
                $batch = $this->getRecord();

                $question = $this->questionAttributes($data);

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
