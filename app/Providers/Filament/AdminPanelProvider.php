<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\TrainingBackups;
use App\Filament\Resources\DepartmentResource;
use App\Filament\Resources\PositionResource;
use App\Filament\Resources\TeamResource;
use App\Filament\Resources\TrainingAuditEntryResource;
use App\Filament\Resources\TrainingBatchResource;
use App\Filament\Resources\TrainingCategoryResource;
use App\Filament\Resources\UserResource;
use App\Filament\Widgets\ActionQueueWidget;
use App\Filament\Widgets\DepartmentComplianceChart;
use App\Filament\Widgets\RecentBatchesWidget;
use App\Filament\Widgets\TrainingOverviewWidget;
use Filament\Panel;

class AdminPanelProvider extends TrainingPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->trainingPanel($panel)
            ->default()
            ->id('admin')
            ->path('admin')
            ->pages([Dashboard::class, TrainingBackups::class])
            ->widgets([
                TrainingOverviewWidget::class,
                DepartmentComplianceChart::class,
                ActionQueueWidget::class,
                RecentBatchesWidget::class,
            ])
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
