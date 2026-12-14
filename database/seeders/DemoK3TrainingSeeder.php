<?php

namespace Database\Seeders;

use App\Enums\TrainingRole;
use App\Models\TrainingBatch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DemoK3TrainingSeeder extends Seeder
{
    public const TITLE = 'K3 Dasar: Kenali dan Laporkan Bahaya (Demo)';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Batch demo hanya untuk lingkungan lokal atau pengujian.');
        }

        $member = User::query()->where('email', 'member@training-sme.test')->where('role', TrainingRole::Member->value)->firstOrFail();
        $sme = User::query()->where('email', 'sme@training-sme.test')->where('role', TrainingRole::Sme->value)->firstOrFail();

        $path = 'training/demo/k3-dasar.pdf';
        $contents = file_get_contents(database_path('fixtures/member-demo/k3-dasar.pdf'));

        if ($contents === false || ! Storage::disk('local')->put($path, $contents)) {
            throw new RuntimeException('PDF materi K3 gagal disimpan.');
        }

        DB::transaction(function () use ($member, $sme, $path): void {
            $batch = TrainingBatch::firstOrCreate(['title' => self::TITLE], [
                'scheduled_on' => today(),
                'description' => 'Kenali bahaya di tempat kerja, pahami kejadian nyaris celaka, dan praktikkan cara melapor dengan jelas.',
            ]);

            $batch->assignments()->withTrashed()->firstOrCreate(['member_id' => $member->id], ['sme_id' => $sme->id]);
            $batch->materials()->firstOrCreate(['position' => 1], [
                'title' => 'Mengenali dan melaporkan bahaya kerja',
                'pdf_path' => $path,
            ]);

            $questions = [
                ['Kotak menutup sebagian jalur keluar. Apa yang perlu dilaporkan?', ['Jumlah kotak yang dikirim', 'Akses keluar yang terhalang', 'Warna penanda di dinding'], 1],
                ['Apa bedanya bahaya dan risiko?', ['Bahaya adalah sumber potensi cedera; risiko mempertimbangkan peluang dan dampaknya', 'Bahaya hanya ada saat benar-benar terjadi cedera', 'Risiko selalu berarti cedera ringan'], 0],
                ['Rekan hampir terpeleset tetapi tidak cedera. Kejadian ini termasuk apa?', ['Kondisi normal karena tidak ada cedera', 'Insiden dengan cedera', 'Kejadian nyaris celaka'], 2],
                ['Mengapa kejadian nyaris celaka tetap dilaporkan?', ['Agar penyebabnya bisa ditangani sebelum ada cedera', 'Agar hanya kejadian yang menyebabkan kerusakan tercatat', 'Agar peristiwa yang sama dapat diabaikan nanti'], 0],
                ['Apa isi laporan bahaya yang paling membantu?', ['Nama orang yang dianggap bersalah saja', 'Waktu, lokasi, dan fakta yang diamati', 'Perkiraan penyebab tanpa informasi lokasi'], 1],
                ['Jika melihat peralatan rusak di luar kewenanganmu, apa langkah yang tepat?', ['Langsung perbaiki sendiri', 'Coba operasikan untuk memastikan kerusakan', 'Laporkan lewat jalur resmi dan ikuti prosedur setempat'], 2],
                ['Siapa yang perlu diberi tahu saat menemukan bahaya?', ['Atasan, petugas K3, atau kanal pelaporan sesuai prosedur lokasi', 'Hanya rekan satu meja', 'Pihak luar sebelum memakai jalur internal'], 0],
                ['Mana yang termasuk pengendalian bahaya dari sumbernya?', ['Membatasi jumlah orang yang melintas tanpa mengubah jalur', 'Menambahkan pengingat tanpa mengatasi hambatan', 'Menetapkan area penyimpanan agar barang tidak lagi menutup jalur'], 2],
                ['Untuk rincian penanganan kondisi darurat, acuan mana yang dipakai?', ['Contoh dari modul demo saja', 'Prosedur darurat resmi di lokasi kerja', 'Prosedur dari kantor lain meskipun lokasinya berbeda'], 1],
                ['Apa tujuan utama laporan bahaya?', ['Mencari orang yang perlu disalahkan', 'Memastikan semua temuan ditutup tanpa diperiksa', 'Membantu tim menindaklanjuti kondisi sebelum terulang atau menyebabkan cedera'], 2],
            ];

            foreach ($questions as $index => [$prompt, $choices, $correct]) {
                $batch->questions()->firstOrCreate(['position' => $index + 1], [
                    'prompt' => $prompt,
                    'choices' => $choices,
                    'correct_index' => $correct,
                ]);
            }
        });
    }
}
