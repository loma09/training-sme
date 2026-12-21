@php
    $department = $getRecord();
    $branches = $department->positions->groupBy(fn ($position) => $position->reportsTo?->department_id === $department->id
        ? $position->reports_to_id : 0);
@endphp

<details class="org-department" wire:key="department-hierarchy-{{ $department->id }}">
    <summary>{{ $department->name }}</summary>
    <div class="org-department-content">
        @if ($branches->has(0))
            @include('filament.departments.position-branches', ['branches' => $branches, 'parent' => 0])
        @else
            <p class="org-empty">Belum ada jabatan.</p>
        @endif
    </div>
</details>
