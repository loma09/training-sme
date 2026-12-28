<?php

namespace App\Filament\Pages;

use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingBatch;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;

class Dashboard extends BaseDashboard
{
    public function getTitle(): string|Htmlable
    {
        return 'Dasbor';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return now(TrainingBatch::POST_TEST_TIMEZONE)->locale('id')->translatedFormat('l, j F Y');
    }

    public function getPageClasses(): array
    {
        return ['training-dashboard'];
    }

    protected function getHeaderActions(): array
    {
        $canCreate = Gate::allows('create', TrainingBatch::class);

        return [
            Action::make('compliance')
                ->label('Kepatuhan & evaluasi')
                ->color('gray')
                ->url(route('member.compliance')),
            Action::make('batch')
                ->label($canCreate ? 'Buat batch' : 'Kelola batch')
                ->icon($canCreate ? 'heroicon-o-plus' : 'heroicon-o-calendar-days')
                ->url(TrainingBatchResource::getUrl($canCreate ? 'create' : 'index')),
        ];
    }

    /**
     * @return int|array<string, ?int>
     */
    public function getColumns(): int|array
    {
        return [
            'default' => 1,
            'xl' => 12,
        ];
    }
}
