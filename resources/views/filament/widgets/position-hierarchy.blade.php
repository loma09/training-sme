<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Hierarki jabatan per departemen</x-slot>
        <x-slot name="description">Buka departemen untuk melihat susunan jabatannya.</x-slot>

        <div class="org-departments">
            @forelse ($departments as $department)
                <details class="org-department">
                    <summary>
                        <strong>{{ $department['name'] }}</strong>
                        <span>{{ $department['count'] }} jabatan</span>
                    </summary>
                    <div class="org-department-content">
                        @if ($department['branches']->has(0))
                            @include('filament.widgets.position-branches', ['branches' => $department['branches'], 'parent' => 0])
                        @else
                            <p class="org-empty">Belum ada jabatan.</p>
                        @endif
                    </div>
                </details>
            @empty
                <p class="org-empty">Belum ada departemen.</p>
            @endforelse
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
