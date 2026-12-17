<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class PhaseStatus extends Page
{
    protected static ?string $slug = 'status-fase';

    protected static ?string $navigationLabel = 'Status fase';

    protected static ?string $title = 'Status Tahap Aplikasi';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.phase-status';

    /**
     * @return list<array{phase: string, target: string, status: string, badge: string, items: list<string>}>
     */
    public function getPhases(): array
    {
        return [
            [
                'phase' => 'Fase 1 — Fondasi & Alur SME',
                'target' => 'Aktif sekarang (Target go-live: 25 Januari 2027)',
                'status' => 'Tersedia',
                'badge' => 'success',
                'items' => [
                    'Login bersama untuk HR Admin, SME, Member, dan Super Admin. HR serta SME dapat belajar sebagai peserta ketika ditugaskan.',
                    'Master karyawan (termasuk impor Excel sekali jalan), departemen, tim, dan kategori training',
                    'Batch training (trainer, lokasi, kategori) dan penugasan SME beserta member',
                    'Kehadiran SME, jadwal ulang maksimal 2 kali dengan riwayat percobaan, dan ekspor Excel',
                    'Upload materi berversi (PDF/PPT/PPTX) setelah SME tercatat hadir, persetujuan dan revisi HR',
                    'Template dan impor Excel data transisi (absensi & nilai post-test) tanpa menimpa post-test online',
                    'Audit trail perubahan data, alamat IP, login berhasil/gagal, serta notifikasi email Fase 1',
                ],
            ],
            [
                'phase' => 'Fase 2 — Sosialisasi & Remedial',
                'target' => 'Dijadwalkan akhir Februari 2027',
                'status' => 'Terjadwal',
                'badge' => 'warning',
                'items' => [
                    'Penjadwalan sesi sosialisasi oleh SME dan pencatatan absensi member (termasuk QR check-in)',
                    'Alur remedial dan sosialisasi ulang berantai dengan batas percobaan',
                    'Penyelarasan ambang nilai lulus sebagai parameter sistem dan keterkaitan dengan absensi sosialisasi',
                    'Autentikasi dua faktor (2FA) untuk admin dan notifikasi Web Push',
                ],
            ],
            [
                'phase' => 'Fase 3 — Evaluasi 3 Bulan & Laporan Lengkap',
                'target' => 'Dijadwalkan akhir Maret 2027',
                'status' => 'Terjadwal',
                'badge' => 'gray',
                'items' => [
                    'Pembuatan otomatis tugas evaluasi perilaku Bulan 1, 2, dan 3 setelah member lulus post-test',
                    'Pengingat terjadwal, penandaan status Overdue, dan status Completed otomatis',
                    'Dashboard dan laporan kepatuhan lengkap per peran (termasuk Atasan) dengan ekspor Excel & PDF',
                    'Penyempurnaan pengalaman PWA di perangkat karyawan. Instalasi portal dan halaman saat koneksi putus sudah tersedia.',
                ],
            ],
        ];
    }
}
