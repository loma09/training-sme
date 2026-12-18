<?php

namespace App\Services;

use App\Enums\TrainingRole;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use App\Models\User;
use App\Notifications\MaterialSubmittedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class TrainingMaterialStorage
{
    private const FORMATS = [
        'pdf' => 'application/pdf',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    public const MIME_TYPES = [
        self::FORMATS['pdf'],
        self::FORMATS['ppt'],
        self::FORMATS['pptx'],
    ];

    public function save(
        TrainingBatch $batch,
        ?TrainingMaterial $record,
        string $title,
        ?TemporaryUploadedFile $upload,
        ?int $moduleId = null,
    ): void {
        $disk = Storage::disk('local');
        $directory = $upload ? 'training/materials/'.Str::uuid() : null;

        try {
            $paths = $upload ? $this->storeDocument($upload, $title, $directory) : [];
            $saved = DB::transaction(function () use ($batch, $record, $title, $paths, $moduleId): TrainingMaterial {
                $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($batch->getKey());

                $module = $moduleId === null ? null : $batch->modules()->findOrFail($moduleId);
                if ($module !== null) {
                    Gate::authorize('editModule', [$batch, $module]);
                }

                $submission = [
                    'title' => $title,
                    'training_module_id' => $module?->id,
                    'status' => TrainingMaterial::PENDING,
                    'submitted_by_id' => auth()->id(),
                    'submitted_at' => now(),
                    'submission_token' => (string) Str::uuid(),
                    'reviewed_by_id' => null,
                    'reviewed_at' => null,
                    'review_note' => null,
                    ...$paths,
                ];

                if ($record === null) {
                    Gate::authorize('submitMaterials', $batch);

                    return $batch->materials()->create([
                        ...$submission,
                        'position' => $batch->materials()->max('position') + 1,
                    ]);
                }

                $material = $batch->materials()->findOrFail($record->getKey());
                Gate::authorize('reviseMaterial', [$batch, $material]);
                if ($material->status === TrainingMaterial::APPROVED || $material->publishedVersion()->exists()) {
                    $submission['training_module_id'] = $material->training_module_id;
                }

                $material->versions()->create($material->only([
                    'version', 'title', 'pdf_path', 'source_path', 'status', 'submitted_by_id',
                    'submitted_at', 'reviewed_by_id', 'reviewed_at', 'review_note',
                ]));
                $material->update([...$submission, 'version' => $material->version + 1]);

                return $material->fresh();
            });
        } catch (Throwable $exception) {
            if ($directory !== null) {
                $disk->deleteDirectory($directory);
            }

            throw $exception;
        }

        User::query()->where('role', TrainingRole::HrAdmin->value)->whereNull('deactivated_at')
            ->whereNotNull('email')->each(function (User $user) use ($batch, $saved, $record): void {
                try {
                    Notification::send($user, new MaterialSubmittedNotification($batch, $saved, isRevision: $record !== null));
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
    }

    private function storeDocument(TemporaryUploadedFile $upload, string $title, string $directory): array
    {
        $disk = Storage::disk('local');
        $extension = strtolower($upload->getClientOriginalExtension());

        if (! isset(self::FORMATS[$extension]) || $upload->getMimeType() !== self::FORMATS[$extension]) {
            throw new RuntimeException('Format materi tidak cocok dengan isi file.');
        }

        $name = Str::limit(Str::slug($title), 100, '') ?: 'materi';
        $source = "$directory/$name.$extension";
        $pdf = "$directory/$name.pdf";
        $stream = $upload->readStream();

        if (! is_resource($stream)) {
            throw new RuntimeException('File unggahan tidak dapat dibaca.');
        }

        try {
            if (! $disk->put($source, $stream)) {
                throw new RuntimeException('File materi gagal ditulis.');
            }
        } finally {
            fclose($stream);
        }

        if ($extension === 'pdf') {
            return ['pdf_path' => $pdf, 'source_path' => null];
        }

        $profile = $directory.'/lo-profile';
        $profilePath = str_replace('\\', '/', $disk->path($profile));
        $profileUrl = 'file://'.(str_starts_with($profilePath, '/') ? '' : '/')
            .str_replace('%3A', ':', implode('/', array_map('rawurlencode', explode('/', $profilePath))));

        try {
            $process = new Process([
                config('training.libreoffice_binary'),
                '-env:UserInstallation='.$profileUrl,
                '--headless',
                '--convert-to',
                'pdf:impress_pdf_Export',
                '--outdir',
                $disk->path($directory),
                $disk->path($source),
            ]);
            $process->setTimeout(40)->mustRun();

            if (! $disk->exists($pdf) || $disk->size($pdf) === 0) {
                throw new RuntimeException('Pratinjau PowerPoint gagal dibuat.');
            }
        } finally {
            $disk->deleteDirectory($profile);
        }

        return ['pdf_path' => $pdf, 'source_path' => $source];
    }
}
