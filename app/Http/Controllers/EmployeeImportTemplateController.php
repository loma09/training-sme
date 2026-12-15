<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmployeeDirectoryWorkbook;
use Illuminate\Support\Facades\Gate;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class EmployeeImportTemplateController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        Gate::authorize('create', User::class);

        $path = tempnam(sys_get_temp_dir(), 'employee-template-');
        if ($path === false) {
            throw new RuntimeException('Template tidak bisa dibuat.');
        }

        try {
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('Master karyawan');
            $writer->addRow(Row::fromValues(EmployeeDirectoryWorkbook::COLUMNS));
            $writer->close();
        } catch (Throwable $exception) {
            unlink($path);

            throw $exception;
        }

        return response()->download($path, 'template-master-karyawan.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }
}
