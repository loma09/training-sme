<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingBatch;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class EditTrainingBatch extends EditRecord
{
    protected static string $resource = TrainingBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('materials')
                ->label('Materi')
                ->url(fn (): string => TrainingBatchResource::getUrl('materials', ['record' => $this->getRecord()])),
            Action::make('questions')->label('Soal post-test')
                ->authorize(fn (): bool => Gate::allows('viewQuestions', $this->getRecord()))
                ->url(fn (): string => TrainingBatchResource::getUrl('questions', ['record' => $this->getRecord()])),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['assignments'] = $this->getRecord()->assignments()
            ->orderBy('id')
            ->get(['member_id', 'sme_id'])
            ->toArray();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): TrainingBatch {
            $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($record->getKey());
            $batch->update(Arr::except($data, 'assignments'));
            $batch->syncAssignments($data['assignments']);

            return $batch;
        });
    }
}
