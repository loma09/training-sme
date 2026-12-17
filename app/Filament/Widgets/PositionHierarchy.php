<?php

namespace App\Filament\Widgets;

use App\Models\Position;
use Filament\Widgets\Widget;

class PositionHierarchy extends Widget
{
    protected string $view = 'filament.widgets.position-hierarchy';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $positions = Position::query()->with('department')->withCount('employees')->orderBy('name')->get();

        return ['branches' => $positions->groupBy(fn (Position $position) => $position->reports_to_id ?? 0)];
    }
}
