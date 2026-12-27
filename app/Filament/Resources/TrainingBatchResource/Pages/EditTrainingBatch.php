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
use Illuminate\Validation\ValidationException;

class EditTrainingBatch extends EditRecord
{
    protected static string $resource = TrainingBatchResource::class;

    protected function getRedirectUrl(): string
    {
        return TrainingBatchResource::getUrl('view', ['record' => $this->getRecord()]);
    }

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
            Gate::authorize('update', $batch);
            $batch->fill(Arr::only($data, ['pass_score', 'requires_attendance']));
            if (($batch->isDirty(['pass_score', 'requires_attendance']) && $batch->assignments()->withTrashed()->whereHas('attempts')->exists())
                || ($batch->isDirty('requires_attendance') && DB::table('briefings')->where('training_batch_id', $batch->id)->exists())) {
                throw ValidationException::withMessages(['data.pass_score' => 'Aturan sudah digunakan. Muat ulang halaman.']);
            }
            $batch->update(Arr::except($data, 'assignments'));
            $batch->syncAssignments($data['assignments']);

            return $batch;
        });
    }
}
