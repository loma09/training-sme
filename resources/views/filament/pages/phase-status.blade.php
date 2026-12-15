<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1">
                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                        Peta Rilis Bertahap Sistem Training SME
                    </h2>
                    <p class="text-sm text-gray-600 dark:text-gray-300 max-w-3xl">
                        Halaman ini menampilkan tahap proses yang sudah aktif digunakan dan tahap yang dijadwalkan pada rilis berikutnya.
                        Selama masa transisi sebelum Fase 2 aktif, gunakan menu <strong>Batch training → Data transisi</strong> untuk mengunduh template dan mengimpor absensi serta nilai dari Excel.
                    </p>
                </div>
                <div class="shrink-0">
                    <x-filament::badge color="success" size="lg">
                        Fase 1 Aktif
                    </x-filament::badge>
                </div>
            </div>
        </x-filament::section>

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
            @foreach ($this->getPhases() as $index => $phase)
                <x-filament::section class="flex flex-col justify-between">
                    <x-slot name="heading">
                        <div class="flex items-start justify-between gap-2">
                            <span class="text-base font-bold leading-snug">{{ $phase['phase'] }}</span>
                            <x-filament::badge :color="$phase['badge']" class="shrink-0">
                                {{ $phase['status'] }}
                            </x-filament::badge>
                        </div>
                    </x-slot>

                    <x-slot name="description">
                        {{ $phase['target'] }}
                    </x-slot>

                    <ul class="space-y-2.5 text-sm text-gray-700 dark:text-gray-200">
                        @foreach ($phase['items'] as $item)
                            <li class="flex items-start gap-2.5">
                                @if ($index === 0)
                                    <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300" aria-hidden="true">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" /></svg>
                                    </span>
                                @else
                                    <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400" aria-hidden="true">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-13a.75.75 0 0 0-1.5 0v5c0 .414.336.75.75.75h4a.75.75 0 0 0 0-1.5h-3.25V5Z" clip-rule="evenodd" /></svg>
                                    </span>
                                @endif
                                <span class="leading-relaxed">{{ $item }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-filament::section>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
