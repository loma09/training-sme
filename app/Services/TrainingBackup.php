<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

class TrainingBackup
{
    public function path(): string
    {
        return storage_path('app/backups/training-sme.zip');
    }

    public function create(): void
    {
        $result = Cache::lock('training-sme-backup', 600)->get(function (): bool {
            $directory = dirname($this->path()).'/'.Str::uuid();
            File::ensureDirectoryExists($directory, 0700);

            try {
                $this->dumpDatabase($directory.'/database.sql');
                $this->archive($directory);

                if (! chmod($directory.'/backup.zip', 0600)) {
                    throw new RuntimeException('Izin akses backup tidak dapat diatur.');
                }

                $this->archivePreviousBackup();

                if (! rename($directory.'/backup.zip', $this->path())) {
                    throw new RuntimeException('Cadangan tidak dapat disimpan.');
                }

                $this->pruneHistory();

                return true;
            } finally {
                File::deleteDirectory($directory);
            }
        });

        if ($result !== true) {
            throw new RuntimeException('Pencadangan lain sedang berlangsung.');
        }
    }

    private function archivePreviousBackup(): void
    {
        if (! is_file($this->path())) {
            return;
        }

        $history = dirname($this->path()).'/history';
        File::ensureDirectoryExists($history, 0700);
        $file = $history.'/training-sme-'.now('Asia/Jakarta')->format('Ymd-His-u').'.zip';
        if (! copy($this->path(), $file) || ! chmod($file, 0600)) {
            File::delete($file);

            throw new RuntimeException('Backup sebelumnya tidak dapat diarsipkan.');
        }
    }

    private function pruneHistory(): void
    {
        $archives = glob(dirname($this->path()).'/history/training-sme-*.zip') ?: [];
        rsort($archives, SORT_STRING);
        foreach (array_slice($archives, 6) as $archive) {
            File::delete($archive);
        }
    }

    private function dumpDatabase(string $path): void
    {
        $database = DB::connection()->getConfig();

        if (! in_array($database['driver'], ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Pencadangan ini memerlukan MariaDB.');
        }

        $process = new Process([
            'mariadb-dump', '--no-defaults', '--single-transaction', '--quick', '--skip-add-locks', '--no-tablespaces',
            '--host='.$database['host'], '--port='.$database['port'], '--user='.$database['username'],
            '--ignore-table-data='.$database['database'].'.sessions',
            '--ignore-table-data='.$database['database'].'.password_reset_tokens',
            '--ignore-table-data='.$database['database'].'.cache',
            '--ignore-table-data='.$database['database'].'.cache_locks',
            '--ignore-table-data='.$database['database'].'.jobs',
            '--result-file='.$path,
            $database['database'],
        ], env: ['MYSQL_PWD' => $database['password']], timeout: 45);
        $process->mustRun();

        if (! is_file($path) || filesize($path) === 0) {
            throw new RuntimeException('Cadangan database kosong.');
        }
    }

    private function archive(string $directory): void
    {
        $zip = new ZipArchive;
        if ($zip->open($directory.'/backup.zip', ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Arsip ZIP tidak dapat dibuat.');
        }

        try {
            if (! $zip->addFile($directory.'/database.sql', 'database.sql') || ! $zip->addEmptyDir('materials')) {
                throw new RuntimeException('Isi arsip tidak dapat ditulis.');
            }

            $disk = Storage::disk('local');
            foreach ($disk->allFiles('training') as $file) {
                if (! $zip->addFile($disk->path($file), 'materials/'.$file)) {
                    throw new RuntimeException('File materi tidak dapat ditambahkan ke arsip.');
                }
            }

            if (! $zip->close()) {
                throw new RuntimeException('Arsip ZIP tidak dapat diselesaikan.');
            }
        } catch (\Throwable $exception) {
            unset($zip);

            throw $exception;
        }
    }
}
