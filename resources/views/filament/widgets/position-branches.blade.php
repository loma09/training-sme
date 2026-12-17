<ul class="org-tree">
    @foreach ($branches->get($parent, []) as $position)
        <li>
            <div class="org-tree-row">
                <strong>{{ $position->name }}</strong>
                <span>{{ $position->department->name }}</span>
                <span>{{ $position->employees_count }} karyawan</span>
            </div>
            @if ($branches->has($position->id))
                @include('filament.widgets.position-branches', ['parent' => $position->id])
            @endif
        </li>
    @endforeach
</ul>
