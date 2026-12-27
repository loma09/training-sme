<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Filament\Actions\RemoveTrainingContent;
use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingBatch;
use App\Models\TrainingModule;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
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

    public function getSubheading(): ?string
    {
        return $this->structureLocked()
            ? 'Peserta sudah mulai post-test. Nama modul masih bisa diubah. Untuk menambah modul, minta HR membuat batch lanjutan.'
            : null;
    }

    private function structureLocked(): bool
    {
        $batch = $this->getRecord();

        return $batch->post_test_by_module && $batch->assignments()->withTrashed()->whereHas('moduleAttempts')->exists();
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
                $this->recoverContentAction(),
                $this->moduleAction('addModule', 'Tambah modul')
                    ->hidden(fn (): bool => $this->structureLocked())
                    ->fillForm(fn (): array => ['position' => $this->getRecord()->modules()->max('position') + 1]),
                Action::make('materials')
                    ->label('Daftar materi')
                    ->url(fn (): string => TrainingBatchResource::getUrl('materials', ['record' => $this->getRecord()])),
                Action::make('questions')->label('Soal post-test')
                    ->authorize(fn (): bool => Gate::allows('viewQuestions', $this->getRecord()))
                    ->url(fn (): string => TrainingBatchResource::getUrl('questions', ['record' => $this->getRecord()])),
            ])
            ->recordActions([
                Action::make('uploadHere')->label('Unggah materi')
                    ->visible(fn (TrainingModule $record) => Gate::allows('editModule', [$this->getRecord(), $record]))
                    ->url(fn (TrainingModule $record) => $this->getResourceUrl('materials', [
                        'tableAction' => 'addMaterial', 'tableActionArguments' => ['module' => $record->id],
                    ])),
                Action::make('questionHere')->label('Tambah soal')
                    ->visible(fn (TrainingModule $record) => $this->getRecord()->post_test_by_module
                        && Gate::allows('editModule', [$this->getRecord(), $record]))
                    ->url(fn (TrainingModule $record) => $this->getResourceUrl('questions', [
                        'tableAction' => 'addQuestion', 'tableActionArguments' => ['module' => $record->id],
                    ])),
                $this->moduleAction('editModule', 'Edit modul')
                    ->fillForm(fn (TrainingModule $record): array => $record->only(['title', 'position'])),
                RemoveTrainingContent::make($this->getRecord(), 'modules', 'Hapus modul'),
            ]);
    }

    private function recoverContentAction(): Action
    {
        return Action::make('recoverContent')
            ->label('Alihkan konten lama')
            ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
            ->visible(fn (): bool => $this->getRecord()->orphanedContentOwners()->isNotEmpty())
            ->modalDescription('Alihkan modul, materi, dan soal di batch ini ke SME aktif yang sudah ditugaskan. SME penerima dapat mengelolanya setelah tercatat hadir.')
            ->modalSubmitActionLabel('Alihkan konten')
            ->schema([
                Select::make('previous_owner')->label('Pengelola sebelumnya')->required()->options(function (): array {
                    $owners = $this->getRecord()->orphanedContentOwners();
                    $names = User::query()->whereIn('id', $owners->filter()->all())->pluck('name', 'id');

                    return $owners->mapWithKeys(fn (?int $id): array => $id === null
                        ? ['legacy' => 'Konten lama tanpa pengelola']
                        : [$id => $names->get($id, "Karyawan #{$id}")])->all();
                }),
                Select::make('successor')->label('SME penerima')->required()
                    ->options(fn (): array => $this->getRecord()->activeContentManagers()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->action(function (array $data, Action $action): void {
                DB::transaction(function () use ($data, $action): void {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($this->getRecord()->id);
                    Gate::authorize('update', $batch);

                    $source = $data['previous_owner'] === 'legacy' ? null : (int) $data['previous_owner'];
                    $successor = $batch->activeContentManagers()->lockForUpdate()->find($data['successor']);
                    $fields = "mountedActions.{$action->getNestingIndex()}.data";

                    if (! $batch->orphanedContentOwners()->containsStrict($source)) {
                        throw ValidationException::withMessages(["{$fields}.previous_owner" => 'Konten ini sudah memiliki pengelola aktif.']);
                    }

                    if ($successor === null) {
                        throw ValidationException::withMessages(["{$fields}.successor" => 'Pilih SME aktif yang ditugaskan di batch ini.']);
                    }

                    $batch->transferContent($source, $successor->id);
                }, attempts: 3);

                Notification::make()->success()->title('Konten lama dialihkan')->send();
            });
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
                TextInput::make('position')->label('Urutan')->integer()->minValue(1)->maxValue(65535)->required()
                    ->disabled(fn (?TrainingModule $record): bool => $record !== null && $this->structureLocked()),
            ])
            ->action(function (array $data, ?TrainingModule $record, Action $action): void {
                $batch = $this->getRecord();
                DB::transaction(function () use ($batch, $data, $record, $action): void {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($batch->getKey());

                    $structureLocked = $batch->post_test_by_module && $batch->assignments()->withTrashed()->whereHas('moduleAttempts')->exists();
                    $field = "mountedActions.{$action->getNestingIndex()}.data.position";

                    if (isset($data['position']) && ($record === null || (int) $data['position'] !== (int) $record->position)) {
                        if ($structureLocked) {
                            throw ValidationException::withMessages([$field => 'Urutan terkunci karena peserta sudah mulai post-test.']);
                        }

                        if ($batch->modules()->where('position', $data['position'])
                            ->when($record, fn ($query) => $query->whereKeyNot($record->id))->exists()) {
                            throw ValidationException::withMessages([$field => 'Urutan ini sudah digunakan modul lain.']);
                        }
                    }

                    if ($record !== null) {
                        $module = $batch->modules()->findOrFail($record->getKey());
                        Gate::authorize('editModule', [$batch, $module]);
                        $module->update([...$data, 'authored_by_id' => $module->authored_by_id ?? auth()->id()]);

                        return;
                    }

                    Gate::authorize('submitMaterials', $batch);
                    $batch->modules()->create([...$data, 'authored_by_id' => auth()->id()]);
                });

                Notification::make()->success()->title('Modul disimpan')->send();
            });
    }
}
