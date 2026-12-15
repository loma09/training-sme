<?php

namespace App\Http\Controllers;

use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TrainingMaterialPreviewController extends Controller
{
    public function __invoke(Request $request, TrainingBatch $batch, int $material): BinaryFileResponse
    {
        $record = $batch->materials()->findOrFail($material);
        Gate::authorize('previewMaterial', [$batch, $record]);
        $version = $request->integer('versi');
        if ($version && $version !== (int) $record->version) {
            $record = $record->versions()->where('version', $version)->firstOrFail();
            abort_unless(Gate::allows('viewResults', $batch)
                || $record->submitted_by_id === auth()->id()
                || $record->status === TrainingMaterial::APPROVED, 403);
        }

        $disk = Storage::disk('local');
        abort_unless($disk->exists($record->pdf_path), 404);

        return response()->file($disk->path($record->pdf_path), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
