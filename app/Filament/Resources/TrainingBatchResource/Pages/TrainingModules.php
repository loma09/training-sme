<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingBatch;
use App\Models\TrainingModule;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TrainingModules extends ManageRelatedRecords
{
    protected static string $resource = TrainingBatchResource::class;

    protected static string $relationship = 'modules';

    protected static ?string $breadcrumb = 'Modul';

    public static function canAccess(array $parameters = []): bool
    {
        $batch = $parameters['record'] ?? null;

        return $batch instanceof TrainingBatch && Gate::allows('viewMaterials', $batch);
    }

    public function getTitle(): string
    {
        return 'Modul '.$this->getRecord()->title;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('position')->label('Urutan'),
                TextColumn::make('title')->label('Nama modul')->wrap(),
                TextColumn::make('materials_count')->counts('materials')->label('Jumlah materi'),
                TextColumn::make('questions_count')->counts('questions')->label('Soal post-test')
                    ->visible(fn (): bool => $this->getRecord()->post_test_by_module),
            ])
            ->emptyStateHeading('Belum ada modul')
            ->headerActions([
                $this->moduleAction('addModule', 'Tambah modul')
                    ->fillForm(fn (): array => ['position' => $this->getRecord()->modules()->max('position') + 1]),
                Action::make('materials')
                    ->label('Daftar materi')
                    ->url(fn (): string => TrainingBatchResource::getUrl('materials', ['record' => $this->getRecord()])),
                Action::make('questions')->label('Soal post-test')
                    ->url(fn (): string => TrainingBatchResource::getUrl('questions', ['record' => $this->getRecord()])),
            ])
            ->recordActions([
                $this->moduleAction('editModule', 'Edit modul')
                    ->fillForm(fn (TrainingModule $record): array => $record->only(['title', 'position'])),
            ]);
    }

    private function moduleAction(string $name, string $label): Action
    {
        return Action::make($name)
            ->label($label)
            ->authorize(fn (?TrainingModule $record): bool => $record === null
                ? Gate::allows('submitMaterials', $this->getRecord())
                : Gate::allows('editModule', [$this->getRecord(), $record]))
            ->schema([
                TextInput::make('title')->label('Nama modul')->required()->maxLength(150),
                TextInput::make('position')->label('Urutan')->integer()->minValue(1)->maxValue(65535)->required(),
            ])
            ->action(function (array $data, ?TrainingModule $record, Action $action): void {
                $batch = $this->getRecord();
                DB::transaction(function () use ($batch, $data, $record, $action): void {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($batch->getKey());

                    if ($record !== null) {
                        $module = $batch->modules()->findOrFail($record->getKey());
                        Gate::authorize('editModule', [$batch, $module]);
                        $module->update([...$data, 'authored_by_id' => $module->authored_by_id ?? auth()->id()]);

                        return;
                    }

                    Gate::authorize('submitMaterials', $batch);
                    if ($batch->post_test_by_module && $batch->assignments()->withTrashed()->whereHas('moduleAttempts')->exists()) {
                        throw ValidationException::withMessages([
                            "mountedActions.{$action->getNestingIndex()}.data.title" =>
                                'Peserta sudah mulai post-test. Tambahkan materi ke modul yang ada atau buat batch baru.',
                        ]);
                    }

                    $batch->modules()->create([...$data, 'authored_by_id' => auth()->id()]);
                });

                Notification::make()->success()->title('Modul disimpan')->send();
            });
    }
}
