<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingBatch;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateTrainingBatch extends CreateRecord
{
    protected static string $resource = TrainingBatchResource::class;

    protected function handleRecordCreation(array $data): TrainingBatch
    {
        return DB::transaction(function () use ($data): TrainingBatch {
            $batch = TrainingBatch::create([...Arr::except($data, 'assignments'), 'post_test_by_module' => true]);
            $batch->syncAssignments($data['assignments']);

            return $batch;
        });
    }

    protected function getRedirectUrl(): string
    {
        return TrainingBatchResource::getUrl('index');
    }
}
