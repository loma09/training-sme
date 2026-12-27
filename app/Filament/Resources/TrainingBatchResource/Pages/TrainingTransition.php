<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingBatch;
use App\Services\TrainingTransitionWorkbook;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use OpenSpout\Common\Exception\OpenSpoutException;

class TrainingTransition extends ManageRelatedRecords
{
    protected static string $resource = TrainingBatchResource::class;

    protected static string $relationship = 'assignments';

    protected static ?string $breadcrumb = 'Data transisi';

    public static function canAccess(array $parameters = []): bool
    {
        $batch = $parameters['record'] ?? null;

        return $batch instanceof TrainingBatch && Gate::allows('viewResults', $batch);
    }

    public function getTitle(): string
    {
        return 'Data transisi — '.$this->getRecord()->title;
    }

    public function getSubheading(): ?string
    {
        return 'Arsip absensi dan nilai dari Excel masa peralihan. Disimpan terpisah dari post-test online dan tidak memicu evaluasi perilaku 3 bulan di Kepatuhan & evaluasi.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadTemplate')->label('Unduh template Excel')
                ->url(fn (): string => route('admin.transition.template', $this->getRecord())),
            Action::make('importWorkbook')->label('Impor Excel')
                ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
                ->schema([
                    FileUpload::make('workbook')->label('File Excel')->required()
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->maxSize(5120)->storeFiles(false)->previewable(false)
                        ->helperText('Gunakan template batch ini. Isi Hadir atau Tidak hadir, lalu nilai 0–100 untuk peserta hadir.'),
                ])
                ->action(function (array $data, Action $action, TrainingTransitionWorkbook $workbook): void {
                    Gate::authorize('update', $this->getRecord());
                    $file = $data['workbook'];

                    try {
                        if (! $file instanceof TemporaryUploadedFile || strtolower($file->getClientOriginalExtension()) !== 'xlsx') {
                            throw new InvalidArgumentException('Pilih file Excel .xlsx yang valid.');
                        }

                        $count = $workbook->import($this->getRecord(), $file->getRealPath());
                    } catch (InvalidArgumentException $exception) {
                        Notification::make()->danger()->title('Impor belum berhasil')->body($exception->getMessage())->send();
                        $action->halt();
                    } catch (OpenSpoutException $exception) {
                        report($exception);
                        Notification::make()->danger()->title('File Excel tidak dapat dibaca')->send();
                        $action->halt();
                    }

                    Notification::make()->success()->title("$count catatan transisi diperbarui")->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['member', 'transitionRecord']))
            ->columns([
                TextColumn::make('member.name')->label('Member')->searchable(),
                TextColumn::make('member.email')->label('Email')->searchable(),
                TextColumn::make('transitionRecord.attendance')->label('Kehadiran')
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))->placeholder('—'),
                TextColumn::make('transitionRecord.score')->label('Nilai dari Excel')->placeholder('—'),
                TextColumn::make('transitionRecord.updated_at')->label('Impor terakhir')
                    ->dateTime('d M Y, H:i')->timezone('Asia/Jakarta')->placeholder('—'),
            ]);
    }
}
