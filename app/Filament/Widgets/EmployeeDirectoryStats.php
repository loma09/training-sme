<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class EmployeeDirectoryStats extends StatsOverviewWidget
{
    protected int|array|null $columns = 4;

    protected function getStats(): array
    {
        $counts = User::query()->whereNull('deactivated_at')->whereNotNull('email')->toBase()
            ->selectRaw('COUNT(*) AS active, COUNT(*) - COUNT(manager_id) AS no_manager, COUNT(*) - COUNT(position_id) AS no_position, COUNT(*) - COUNT(whatsapp_number) AS no_whatsapp')
            ->first();

        $filter = fn (string $value): string => UserResource::getUrl(parameters: [
            'filters' => ['directoryStatus' => ['value' => $value], 'active' => ['value' => '1']],
        ]);

        return [
            Stat::make('Akun aktif', $counts->active),
            Stat::make('Tanpa atasan', $counts->no_manager)->color($counts->no_manager ? 'warning' : 'gray')->url($filter('manager')),
            Stat::make('Tanpa jabatan', $counts->no_position)->url($filter('position')),
            Stat::make('Tanpa WhatsApp', $counts->no_whatsapp)->url($filter('whatsapp')),
        ];
    }
}
