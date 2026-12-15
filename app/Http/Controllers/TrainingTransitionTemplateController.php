<?php

namespace App\Http\Controllers;

use App\Models\TrainingBatch;
use App\Services\TrainingTransitionWorkbook;
use Illuminate\Support\Facades\Gate;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class TrainingTransitionTemplateController extends Controller
{
    public function __invoke(TrainingBatch $batch): BinaryFileResponse
    {
        Gate::authorize('viewResults', $batch);

        $path = tempnam(sys_get_temp_dir(), 'training-template-');
        if ($path === false) {
            throw new RuntimeException('Template tidak bisa dibuat.');
        }

        try {
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('Data transisi');
            $writer->addRow(Row::fromValues(TrainingTransitionWorkbook::COLUMNS));

            foreach ($batch->assignments()->with('member')->lazyById() as $assignment) {
                $writer->addRow(Row::fromValues([$assignment->member->email, null, null]));
            }

            $writer->close();
        } catch (Throwable $exception) {
            unlink($path);

            throw $exception;
        }

        return response()->download($path, "template-transisi-batch-{$batch->id}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }
}
