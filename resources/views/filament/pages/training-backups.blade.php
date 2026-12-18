<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Backup terakhir</x-slot>
        <p class="font-medium">{{ $this->latestBackup() ?? 'Belum ada backup' }}</p>
        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
            Arsip ZIP berisi database MariaDB dan file materi. Unduh arsip untuk menyimpan salinan di luar server. Jika penjadwal Laravel berjalan, backup dibuat setiap hari pukul 02.00 WIB.
        </p>
    </x-filament::section>
</x-filament-panels::page>
