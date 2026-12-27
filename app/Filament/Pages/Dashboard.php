<?php

namespace App\Filament\Pages;

use App\Enums\TrainingRole;
use App\Models\TrainingBatch;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    public function getTitle(): string|Htmlable
    {
        return 'Dasbor';
    }

    public function getSubheading(): string|Htmlable|null
    {
        $role = auth()->user()?->role;
        $date = now(TrainingBatch::POST_TEST_TIMEZONE)->locale('id')->translatedFormat('l, j F Y');

        return match ($role) {
            TrainingRole::Sme => "Ringkasan pendampingan SME · {$date}",
            TrainingRole::SuperAdmin => "Pemantauan sistem & kepatuhan training · {$date}",
            default => "Operasional pelatihan & kepatuhan · {$date}",
        };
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
