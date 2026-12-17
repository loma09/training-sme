<?php

namespace App\Filament\Widgets;

use App\Models\Department;
use App\Models\Position;
use Filament\Widgets\Widget;

class PositionHierarchy extends Widget
{
    protected string $view = 'filament.widgets.position-hierarchy';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $departments = Department::query()->orderBy('name')->with([
            'positions' => fn ($query) => $query->with('reportsTo.department')->withCount('employees')->orderBy('name'),
        ])->get();

        return [
            'departments' => $departments->map(fn (Department $department): array => [
                'name' => $department->name,
                'count' => $department->positions->count(),
                'branches' => $department->positions->groupBy(fn (Position $position): int => $position->reportsTo?->department_id === $department->id
                    ? $position->reports_to_id : 0),
            ]),
        ];
    }
}
