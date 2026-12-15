<?php

namespace App\Services;

use App\Models\TrainingBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

class TrainingTransitionWorkbook
{
    public const COLUMNS = ['email_member', 'kehadiran', 'nilai_post_test'];

    public function import(TrainingBatch $batch, string $path): int
    {
        $rows = $this->read($path);

        return DB::transaction(function () use ($batch, $rows): int {
            $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($batch->id);
            Gate::authorize('update', $batch);
            $assignments = $batch->assignments()->with(['member', 'transitionRecord'])->get()
                ->keyBy(fn ($assignment): string => strtolower($assignment->member->email));

            $changed = 0;
            foreach ($rows as $email => $row) {
                $assignment = $assignments->get($email);
                if ($assignment === null) {
                    throw new InvalidArgumentException("Baris {$row['line']}: email bukan peserta aktif di batch ini.");
                }

                $record = $assignment->transitionRecord ?? $assignment->transitionRecord()->make();
                $record->fill(['attendance' => $row['attendance'], 'score' => $row['score']]);

                if (! $record->exists || $record->isDirty()) {
                    $record->imported_by_id = auth()->id();
                    $record->save();
                    $changed++;
                }
            }

            return $changed;
        });
    }

    private function read(string $path): array
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $reader->open($path);
        $rows = [];
        $line = 0;

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $cells = $row->toArray();

                    if ($line === 1) {
                        if (array_slice($cells, 0, 3) !== self::COLUMNS) {
                            throw new InvalidArgumentException('Kolom tidak sesuai. Unduh dan gunakan template dari batch ini.');
                        }

                        continue;
                    }

                    [$email, $attendance, $score] = array_pad(array_slice($cells, 0, 3), 3, null);
                    $attendance = strtolower(is_string($attendance) ? trim($attendance) : '');
                    $email = strtolower(is_string($email) ? trim($email) : '');

                    if ($attendance === '' && ($score === null || $score === '')) {
                        continue;
                    }

                    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || isset($rows[$email])) {
                        throw new InvalidArgumentException("Baris $line: email member tidak valid atau muncul lebih dari sekali.");
                    }

                    if (! in_array($attendance, ['hadir', 'tidak hadir'], true)) {
                        throw new InvalidArgumentException("Baris $line: kehadiran harus Hadir atau Tidak hadir.");
                    }

                    $score = is_string($score) ? str_replace(',', '.', trim($score)) : $score;
                    if ($score === '') {
                        $score = null;
                    }

                    if ($score !== null && ($attendance !== 'hadir' || ! is_numeric($score) || $score < 0 || $score > 100)) {
                        throw new InvalidArgumentException("Baris $line: nilai harus 0–100 dan hanya boleh diisi untuk peserta hadir.");
                    }

                    $rows[$email] = [
                        'line' => $line,
                        'attendance' => $attendance,
                        'score' => $score === null ? null : round((float) $score, 2),
                    ];
                }

                break;
            }
        } finally {
            $reader->close();
        }

        if ($rows === []) {
            throw new InvalidArgumentException('Belum ada baris absensi atau nilai yang diisi.');
        }

        return $rows;
    }
}
