<?php

namespace App\Providers\Filament;

use App\Filament\Pages\PhaseStatus;
use App\Filament\Resources\DepartmentResource;
use App\Filament\Resources\PositionResource;
use App\Filament\Resources\TeamResource;
use App\Filament\Resources\TrainingAuditEntryResource;
use App\Filament\Resources\TrainingBatchResource;
use App\Filament\Resources\TrainingCategoryResource;
use App\Filament\Resources\UserResource;
use App\Filament\Widgets\PhaseOneStatsOverview;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;

class WorkspacePanelProvider extends TrainingPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->trainingPanel($panel)
            ->id('workspace')
            ->path('member/kelola')
            ->navigationItems([
                NavigationItem::make('Training Saya')
                    ->url(fn (): string => route('member.index'))
                    ->icon(Heroicon::OutlinedBookOpen)
                    ->sort(-10),
            ])
            ->pages([Dashboard::class, PhaseStatus::class])
            ->widgets([PhaseOneStatsOverview::class])
            ->resources([
                TrainingBatchResource::class,
                UserResource::class,
                DepartmentResource::class,
                PositionResource::class,
                TeamResource::class,
                TrainingCategoryResource::class,
                TrainingAuditEntryResource::class,
            ]);
    }
}
