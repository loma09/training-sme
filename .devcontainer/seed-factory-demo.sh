#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
[[ "${CODESPACES:-}" == true ]] || { echo 'Jalankan skrip ini di GitHub Codespaces.' >&2; exit 1; }

docker compose -p training-sme-codespaces --env-file .env.codespaces exec -T --user www-data app php <<'PHP'
<?php

use App\Enums\TrainingRole;
use App\Models\SmeTrainingSession;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use App\Models\User;
use Database\Seeders\FactoryEmployeeDemoSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('local', 'testing')) {
    throw new RuntimeException('Data dummy hanya untuk lingkungan demo.');
}

$title = 'Kepatuhan SOP Teknis & Keselamatan Kerja (K3) (Demo)';
$modules = [
    [
        'Kepatuhan SOP Teknis & Keselamatan Kerja (K3)',
        'k3-dasar.pdf',
        'Jika jalur keluar terhalang barang, apa yang harus diperhatikan?',
        ['Akses keluar yang terhalang harus dilaporkan', 'Cukup menghitung barang', 'Tunggu sampai giliran berikutnya'],
    ],
    [
        'Pengendalian Dokumen Kerja',
        'pengantar.pdf',
        'Apa yang perlu diperiksa sebelum memakai dokumen kerja?',
        ['Pastikan versi dokumen yang digunakan masih berlaku', 'Pilih dokumen yang paling lama', 'Gunakan salinan yang formatnya paling singkat'],
    ],
    [
        'Pemeriksaan dan Pelaporan',
        'alur-kerja.pdf',
        'Apa yang harus dilakukan saat menemukan ketidaksesuaian?',
        ['Catat temuan dan laporkan sesuai prosedur', 'Abaikan jika belum ada keluhan', 'Ubah hasil pemeriksaan tanpa catatan'],
    ],
];

Cache::lock('codespace-factory-demo', 60)->block(10, function () use ($app, $title, $modules): void {
    $accounts = [];
    foreach (['member' => TrainingRole::Member, 'sme' => TrainingRole::Sme, 'hr' => TrainingRole::HrAdmin] as $name => $role) {
        $accounts[$name] = User::query()
            ->where('email', "$name@training-sme.test")
            ->where('role', $role->value)
            ->firstOrFail();
    }

    $app->make(FactoryEmployeeDemoSeeder::class)->__invoke();

    if (TrainingBatch::where('title', $title)->exists()) {
        echo "Batch demo sudah ada. Data yang ada dipertahankan.\n";
        return;
    }

    foreach ($modules as [, $filename]) {
        $path = "training/demo-factory/$filename";
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            $contents = file_get_contents(database_path("fixtures/member-demo/$filename"));
            if ($contents === false || ! $disk->put($path, $contents)) {
                throw new RuntimeException("Gagal menyiapkan materi $filename.");
            }
        }
    }

    DB::transaction(function () use ($title, $modules, $accounts): void {
        $batch = TrainingBatch::create([
            'title' => $title,
            'scheduled_on' => today(TrainingBatch::POST_TEST_TIMEZONE),
            'description' => 'Contoh pelatihan pabrik dengan materi dan post-test berurutan.',
            'post_test_by_module' => true,
        ]);
        $batch->assignments()->create(['member_id' => $accounts['member']->id, 'sme_id' => $accounts['sme']->id]);
        $batch->smeSessions()->create([
            'sme_id' => $accounts['sme']->id,
            'number' => 1,
            'scheduled_on' => $batch->scheduled_on,
            'status' => SmeTrainingSession::ATTENDED,
            'recorded_by_id' => $accounts['hr']->id,
            'recorded_at' => now(),
        ]);

        foreach ($modules as $index => [$name, $filename, $question, $choices]) {
            $position = $index + 1;
            $module = $batch->modules()->create(['title' => $name, 'position' => $position, 'authored_by_id' => $accounts['sme']->id]);
            $batch->materials()->create([
                'title' => $name,
                'position' => $position,
                'training_module_id' => $module->id,
                'pdf_path' => "training/demo-factory/$filename",
                'status' => TrainingMaterial::APPROVED,
                'submitted_by_id' => $accounts['sme']->id,
                'submitted_at' => now(),
                'reviewed_by_id' => $accounts['hr']->id,
                'reviewed_at' => now(),
            ]);
            $batch->questions()->create([
                'prompt' => $question,
                'choices' => $choices,
                'correct_index' => 0,
                'position' => $position,
                'training_module_id' => $module->id,
                'authored_by_id' => $accounts['sme']->id,
            ]);
        }
    });

    echo "Batch demo siap di akun member@training-sme.test. Terdapat tiga modul, tiga PDF, dan satu post-test per modul.\n";
});
PHP
