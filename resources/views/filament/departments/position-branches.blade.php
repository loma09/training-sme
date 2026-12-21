<ul class="org-tree">
    @foreach ($branches->get($parent, []) as $position)
        <li>
            <div class="org-tree-row">
                <strong>{{ $position->name }}</strong>
                @if ($parent === 0 && $position->reportsTo)
                    <span>Melapor ke {{ $position->reportsTo->name }} · {{ $position->reportsTo->department->name }}</span>
                @endif
                <span>{{ $position->employees_count }} karyawan</span>
            </div>
            @if ($branches->has($position->id))
                @include('filament.departments.position-branches', ['parent' => $position->id])
            @endif
        </li>
    @endforeach
</ul>
