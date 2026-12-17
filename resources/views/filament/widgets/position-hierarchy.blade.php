<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Hierarki jabatan</x-slot>
        <x-slot name="description">Lihat jabatan yang saling terhubung, termasuk lintas departemen.</x-slot>
        @if ($branches->has(0))
            @include('filament.widgets.position-branches', ['parent' => 0])
        @else
            <p class="org-empty">Belum ada jabatan. Tambahkan jabatan lewat menu Kelola jabatan.</p>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
