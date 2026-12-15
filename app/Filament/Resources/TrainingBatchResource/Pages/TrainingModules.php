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
use Illuminate\Support\Facades\Gate;

class TrainingModules extends ManageRelatedRecords
{
    protected static string $resource = TrainingBatchResource::class;

    protected static string $relationship = 'modules';

    protected static ?string $breadcrumb = 'Modul';

    public static function canAccess(array $parameters = []): bool
    {
        $batch = $parameters['record'] ?? null;

        return $batch instanceof TrainingBatch && Gate::allows('update', $batch);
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
            ])
            ->emptyStateHeading('Belum ada modul')
            ->headerActions([
                $this->moduleAction('addModule', 'Tambah modul')
                    ->fillForm(fn (): array => ['position' => $this->getRecord()->modules()->max('position') + 1]),
                Action::make('materials')
                    ->label('Daftar materi')
                    ->url(fn (): string => TrainingBatchResource::getUrl('materials', ['record' => $this->getRecord()])),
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
            ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
            ->schema([
                TextInput::make('title')->label('Nama modul')->required()->maxLength(150),
                TextInput::make('position')->label('Urutan')->integer()->minValue(1)->maxValue(65535)->required(),
            ])
            ->action(function (array $data, ?TrainingModule $record): void {
                $batch = $this->getRecord();
                Gate::authorize('update', $batch);

                if ($record === null) {
                    $batch->modules()->create($data);
                } else {
                    $batch->modules()->findOrFail($record->getKey())->update($data);
                }

                Notification::make()->success()->title('Modul disimpan')->send();
            });
    }
}
