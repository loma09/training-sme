<ul class="org-tree">
    @foreach ($branches->get($parent, []) as $position)
        <li>
            <div class="org-tree-row">
                <strong>{{ $position->name }}</strong>
                @if ($parent === 0 && $position->reportsTo)
                    <span>Melapor ke {{ $position->reportsTo->name }} · {{ $position->reportsTo->department->name }}</span>
                @endif
                <span>{{ $position->employees_count }} karyawan</span>
                @can('update', $position)
                    <x-filament::button type="button" size="xs" outlined
                        wire:click.stop="mountAction('positionEmployees', { department: {{ $position->department_id }}, position: {{ $position->id }} })"
                        aria-label="Kelola karyawan {{ $position->name }}">
                        Karyawan
                    </x-filament::button>
                @endcan
                @can('delete', $position)
                    <x-filament::button
                        type="button"
                        size="xs"
                        color="danger"
                        outlined
                        wire:click.stop="mountAction('deletePosition', { department: {{ $position->department_id }}, position: {{ $position->id }} })"
                        aria-label="Hapus jabatan {{ $position->name }}"
                    >
                        Hapus
                    </x-filament::button>
                @endcan
            </div>
            @if ($branches->has($position->id))
                @include('filament.departments.position-branches', ['parent' => $position->id])
            @endif
        </li>
    @endforeach
</ul>
