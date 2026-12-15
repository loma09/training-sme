<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use App\Notifications\MaterialReviewedNotification;
use App\Services\TrainingMaterialStorage;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Throwable;

class TrainingMaterials extends ManageRelatedRecords
{
    protected static string $resource = TrainingBatchResource::class;

    protected static string $relationship = 'materials';

    protected static ?string $breadcrumb = 'Materi';

    private const STATUSES = [
        TrainingMaterial::APPROVED => 'Disetujui',
        TrainingMaterial::REJECTED => 'Perlu revisi',
        TrainingMaterial::PENDING => 'Menunggu persetujuan',
    ];

    public static function canAccess(array $parameters = []): bool
    {
        $batch = $parameters['record'] ?? null;

        return $batch instanceof TrainingBatch && Gate::allows('viewMaterials', $batch);
    }

    public function getTitle(): string
    {
        return 'Materi — '.$this->getRecord()->title;
    }

    public function getSubheading(): ?string
    {
        return auth()->user()->role === TrainingRole::Sme && Gate::denies('submitMaterials', $this->getRecord())
            ? 'HR perlu mencatat kehadiranmu sebelum kamu bisa mengajukan materi.'
            : null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                $query->with(['submitter', 'trainingModule']);

                if (auth()->user()->role === TrainingRole::Sme) {
                    $query->where(fn (Builder $materials) => $materials
                        ->where('submitted_by_id', auth()->id())
                        ->orWhere('status', TrainingMaterial::APPROVED));
                }

                return $query;
            })
            ->columns([
                TextColumn::make('position')->label('Urutan'),
                TextColumn::make('title')->label('Judul')->wrap(),
                TextColumn::make('trainingModule.title')->label('Modul')->placeholder('Materi umum')->wrap(),
                TextColumn::make('version')->label('Versi'),
                TextColumn::make('submitter.name')->label('Pengunggah')->placeholder('—'),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => self::STATUSES[$state])
                    ->color(fn (string $state): string => match ($state) {
                        TrainingMaterial::APPROVED => 'success',
                        TrainingMaterial::REJECTED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('review_note')->label('Catatan HR')->wrap()->placeholder('—'),
            ])
            ->emptyStateHeading('Belum ada materi')
            ->headerActions([
                Action::make('modules')
                    ->label('Kelola modul')
                    ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
                    ->url(fn (): string => TrainingBatchResource::getUrl('modules', ['record' => $this->getRecord()])),
                $this->materialAction('addMaterial', 'Unggah materi', creating: true),
            ])
            ->recordActions([
                Action::make('preview')->label('Pratinjau')
                    ->authorize(fn (TrainingMaterial $record): bool => Gate::allows('previewMaterial', [$this->getRecord(), $record]))
                    ->url(fn (TrainingMaterial $record): string => route('admin.materials.preview', [$this->getRecord(), $record->id]))
                    ->openUrlInNewTab(),
                Action::make('versions')->label('Riwayat versi')
                    ->authorize(fn (TrainingMaterial $record): bool => Gate::allows('previewMaterial', [$this->getRecord(), $record]))
                    ->modalHeading('Riwayat versi materi')
                    ->modalSubmitAction(false)
                    ->modalContent(fn (TrainingMaterial $record) => view('filament.training-material-versions', [
                        'batch' => $this->getRecord(),
                        'material' => $record,
                        'statuses' => self::STATUSES,
                        'versions' => $record->versions()
                            ->when(auth()->user()->role === TrainingRole::Sme, fn (Builder $query) => $query
                                ->where(fn (Builder $versions) => $versions->where('submitted_by_id', auth()->id())
                                    ->orWhere('status', TrainingMaterial::APPROVED)))
                            ->get(),
                    ])),
                $this->materialAction('editMaterial', 'Revisi materi')
                    ->fillForm(fn (TrainingMaterial $record): array => $record->only(['title', 'training_module_id'])),
                Action::make('moveMaterial')
                    ->label('Atur modul')
                    ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
                    ->fillForm(fn (TrainingMaterial $record): array => $record->only('training_module_id'))
                    ->schema([$this->moduleSelect()])
                    ->action(function (array $data, TrainingMaterial $record): void {
                        $batch = $this->getRecord();
                        Gate::authorize('update', $batch);

                        DB::transaction(function () use ($batch, $record, $data): void {
                            $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($batch->getKey());
                            $batch->materials()->findOrFail($record->id)
                                ->update(['training_module_id' => $data['training_module_id'] ?? null]);
                        });

                        Notification::make()->success()->title('Modul materi diperbarui')->send();
                    }),
                $this->reviewAction('approveMaterial', 'Setujui', TrainingMaterial::APPROVED),
                $this->reviewAction('rejectMaterial', 'Tolak', TrainingMaterial::REJECTED),
            ]);
    }

    private function moduleSelect(): Select
    {
        return Select::make('training_module_id')
            ->label('Modul')
            ->placeholder('Materi umum')
            ->options(fn (): array => $this->getRecord()->modules()->pluck('title', 'id')->all())
            ->rules(fn (): array => [Rule::exists('training_modules', 'id')->where('training_batch_id', $this->getRecord()->id)]);
    }

    private function materialAction(string $name, string $label, bool $creating = false): Action
    {
        return Action::make($name)
            ->label($label)
            ->authorize(fn (?TrainingMaterial $record): bool => $creating
                ? Gate::allows('submitMaterials', $this->getRecord())
                : $record !== null && Gate::allows('reviseMaterial', [$this->getRecord(), $record]))
            ->modalSubmitActionLabel('Ajukan ke HR')
            ->schema([
                TextInput::make('title')->label('Judul materi')->required()->maxLength(150),
                $this->moduleSelect(),
                FileUpload::make('document')
                    ->label($creating ? 'File materi' : 'File pengganti')
                    ->required($creating)
                    ->acceptedFileTypes(TrainingMaterialStorage::MIME_TYPES)
                    ->maxSize(10240)
                    ->storeFiles(false)
                    ->previewable(false)
                    ->helperText($creating
                        ? 'PDF, PPT, atau PPTX. Maksimal 10 MB.'
                        : 'Kosongkan untuk tetap memakai file sekarang. Revisi perlu disetujui HR.'),
            ])
            ->action(function (array $data, Action $action, ?TrainingMaterial $record, TrainingMaterialStorage $storage): void {
                $batch = $this->getRecord();

                if ($record === null) {
                    Gate::authorize('submitMaterials', $batch);
                } else {
                    Gate::authorize('reviseMaterial', [$batch, $record]);
                }

                $upload = $data['document'] ?? null;
                if (($upload !== null && ! $upload instanceof TemporaryUploadedFile) || ($record === null && $upload === null)) {
                    Notification::make()->danger()->title('Unggah file materi yang valid.')->send();
                    $action->halt();
                }

                try {
                    $moduleId = isset($data['training_module_id']) ? (int) $data['training_module_id'] : null;
                    $storage->save($batch, $record, $data['title'], $upload, $moduleId);
                } catch (RuntimeException $exception) {
                    report($exception);

                    Notification::make()->danger()
                        ->title('Materi gagal disimpan')
                        ->body('Periksa format file. Untuk PowerPoint yang gagal dikonversi, ekspor ke PDF lalu unggah PDF-nya.')
                        ->send();

                    $action->halt();
                }

                Notification::make()->success()->title('Materi diajukan ke HR')->send();
            });
    }

    private function reviewAction(string $name, string $label, string $status): Action
    {
        return Action::make($name)
            ->label($label)
            ->color($status === TrainingMaterial::APPROVED ? 'success' : 'danger')
            ->authorize(fn (TrainingMaterial $record): bool => Gate::allows('reviewMaterial', [$this->getRecord(), $record]))
            ->fillForm(fn (TrainingMaterial $record): array => ['submission_token' => $record->submission_token])
            ->schema([
                Hidden::make('submission_token')->required(),
                Textarea::make('review_note')->label('Catatan untuk SME')->maxLength(1000)
                    ->required($status === TrainingMaterial::REJECTED),
            ])
            ->action(function (array $data, TrainingMaterial $record, Action $action) use ($status): void {
                $batch = $this->getRecord();
                Gate::authorize('update', $batch);

                $reviewed = DB::transaction(function () use ($batch, $record, $data, $status): ?TrainingMaterial {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($batch->id);
                    $material = $batch->materials()->findOrFail($record->id);

                    if ($material->status !== TrainingMaterial::PENDING || $material->submission_token !== $data['submission_token']) {
                        return null;
                    }

                    Gate::authorize('reviewMaterial', [$batch, $material]);
                    $material->update([
                        'status' => $status,
                        'reviewed_by_id' => auth()->id(),
                        'reviewed_at' => now(),
                        'review_note' => $data['review_note'] ?? null,
                    ]);

                    return $material->fresh('submitter');
                });

                if ($reviewed === null) {
                    Notification::make()->warning()->title('Materi sudah berubah. Buka ulang sebelum menilai.')->send();
                    $action->halt();
                }

                try {
                    $reviewed->submitter?->notify(new MaterialReviewedNotification($batch, $reviewed));
                } catch (Throwable $exception) {
                    report($exception);
                }

                Notification::make()->success()
                    ->title($status === TrainingMaterial::APPROVED ? 'Materi disetujui' : 'Materi dikembalikan untuk revisi')
                    ->send();
            });
    }
}
