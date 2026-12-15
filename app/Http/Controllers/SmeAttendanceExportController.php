<?php

namespace App\Http\Controllers;

use App\Models\SmeTrainingSession;
use App\Models\TrainingBatch;
use Illuminate\Support\Facades\Gate;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class SmeAttendanceExportController extends Controller
{
    public function __invoke(TrainingBatch $batch): BinaryFileResponse
    {
        Gate::authorize('viewResults', $batch);

        $path = tempnam(sys_get_temp_dir(), 'training-xlsx-');
        if ($path === false) {
            throw new RuntimeException('File ekspor tidak bisa dibuat.');
        }

        try {
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('Kehadiran SME');
            $writer->addRow(Row::fromValues([
                'Batch', 'Kategori', 'Trainer', 'Lokasi', 'SME', 'Percobaan', 'Tanggal',
                'Kehadiran', 'Alasan', 'Dicatat oleh',
            ]));

            $batch->load('trainingCategory');

            foreach ($batch->smeSessions()->with(['sme', 'recordedBy'])->lazyById() as $session) {
                $values = [
                    $batch->title,
                    $batch->trainingCategory?->name,
                    $batch->trainer,
                    $batch->location,
                    $session->sme->name,
                    $session->number,
                    $session->scheduled_on->toDateString(),
                    match ($session->status) {
                        SmeTrainingSession::ATTENDED => 'Hadir',
                        SmeTrainingSession::ABSENT => 'Tidak hadir',
                        default => 'Terjadwal',
                    },
                    $session->reason,
                    $session->recordedBy?->name,
                ];

                $writer->addRow(new Row(array_map(
                    fn ($value): Cell => is_string($value) ? new StringCell($value, null) : Cell::fromValue($value),
                    $values,
                )));
            }

            $writer->close();
        } catch (Throwable $exception) {
            unlink($path);

            throw $exception;
        }

        return response()->download($path, "kehadiran-sme-{$batch->id}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }
}
