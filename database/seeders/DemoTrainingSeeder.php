<?php

namespace Database\Seeders;

use App\Enums\TrainingRole;
use App\Models\TrainingBatch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DemoTrainingSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Batch demo hanya untuk lingkungan lokal atau pengujian.');
        }

        $member = User::query()->where('email', 'member@training-sme.test')->where('role', TrainingRole::Member->value)->firstOrFail();
        $sme = User::query()->where('email', 'sme@training-sme.test')->where('role', TrainingRole::Sme->value)->firstOrFail();
        $disk = Storage::disk('local');
        $directory = 'training/demo';

        foreach (['pengantar.pdf', 'alur-kerja.pdf', 'alur-kerja.pptx'] as $filename) {
            if (! $disk->put("$directory/$filename", file_get_contents(database_path("fixtures/member-demo/$filename")))) {
                throw new RuntimeException("Materi demo gagal disimpan: $filename");
            }
        }

        DB::transaction(function () use ($member, $sme, $directory): void {
            $batch = TrainingBatch::firstOrCreate(['title' => 'Pengendalian dokumen kerja (Demo)'], [
                'scheduled_on' => today(),
                'description' => 'Pelajari cara memeriksa versi dokumen, melaporkan ketidaksesuaian, dan mencatat persetujuan.',
            ]);

            $batch->assignments()->firstOrCreate(['member_id' => $member->id], ['sme_id' => $sme->id]);

            $batch->materials()->firstOrCreate(['position' => 1], [
                'title' => 'Pengantar pengendalian dokumen',
                'pdf_path' => "$directory/pengantar.pdf",
            ]);

            $batch->materials()->firstOrCreate(['position' => 2], [
                'title' => 'Alur pemeriksaan dan pelaporan',
                'pdf_path' => "$directory/alur-kerja.pdf",
                'source_path' => "$directory/alur-kerja.pptx",
            ]);

            $questions = [
                ['Apa yang diperiksa sebelum memakai dokumen?', ['Nomor revisi dan status persetujuan', 'Ukuran logo', 'Nama printer'], 0],
                ['Di mana mencari versi dokumen yang berlaku?', ['Di folder pribadi', 'Di sumber dokumen resmi', 'Di pesan pribadi'], 1],
                ['Apa yang dilakukan jika versi berbeda dari sumber resmi?', ['Mengabaikannya', 'Memakai keduanya', 'Tunda penggunaan dan laporkan'], 2],
                ['Informasi apa yang dicatat saat melaporkan selisih?', ['Nomor dokumen, revisi, dan temuan', 'Merek perangkat', 'Warna sampul'], 0],
                ['Siapa yang menindaklanjuti laporan?', ['Siapa saja yang menerima salinan', 'Penanggung jawab dokumen', 'Peserta training lain'], 1],
                ['Kapan dokumen revisi dapat dipakai?', ['Saat draf dibuat', 'Saat file dikirim ke rekan', 'Setelah disetujui dan dipublikasikan'], 2],
                ['Apa yang membantu menelusuri keputusan revisi?', ['Riwayat persetujuan', 'Ukuran file', 'Posisi nama di folder'], 0],
                ['Apa yang dilakukan dengan salinan yang sudah tidak berlaku?', ['Dijadikan sumber acuan baru', 'Dipisahkan dari dokumen yang berlaku', 'Dibagikan ulang'], 1],
                ['Jika status persetujuan belum jelas, tindakan yang tepat adalah…', ['Langsung gunakan', 'Ubah status sendiri', 'Minta konfirmasi penanggung jawab'], 2],
                ['Apa tujuan utama pengendalian dokumen?', ['Memastikan orang memakai versi yang berlaku', 'Menambah jumlah salinan', 'Membatasi ukuran PDF'], 0],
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
