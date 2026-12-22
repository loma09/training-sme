<?php

namespace App\Filament\Actions;

use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use App\Models\TrainingModule;
use App\Models\TrainingQuestion;
use Filament\Actions\DeleteAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class RemoveTrainingContent
{
    public static function make(TrainingBatch $batch, string $relation, string $label): DeleteAction
    {
        return DeleteAction::make()->label($label)
            ->authorize(fn (TrainingModule|TrainingMaterial|TrainingQuestion $record): bool => Gate::allows('deleteContent', [$batch, $record]))
            ->using(function (TrainingModule|TrainingMaterial|TrainingQuestion $record) use ($batch, $relation): bool {
                return DB::transaction(function () use ($batch, $record, $relation): bool {
                    $locked = TrainingBatch::query()->lockForUpdate()->findOrFail($batch->id);
                    $content = $locked->{$relation}()->findOrFail($record->getKey());
                    Gate::authorize('deleteContent', [$locked, $content]);
                    $deleted = (bool) $content->delete();

                    if ($deleted && $content instanceof TrainingMaterial) {
                        $paths = array_values(array_unique(array_filter(
                            [$content->pdf_path, $content->source_path],
                            fn (?string $path): bool => $path !== null && preg_match('~^training/materials/[a-f0-9-]{36}/[^/]+$~i', $path),
                        )));
                        if ($paths !== []) {
                            DB::afterCommit(fn () => Storage::disk('local')->delete($paths));
                        }
                    }

                    return $deleted;
                });
            });
    }
}
