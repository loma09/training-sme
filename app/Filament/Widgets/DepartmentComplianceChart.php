<?php

namespace App\Filament\Widgets;

use App\Enums\TrainingRole;
use App\Models\TrainingAssignment;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

class DepartmentComplianceChart extends ChartWidget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = [
        'default' => 'full',
        'xl' => 7,
    ];

    protected ?string $maxHeight = '320px';

    public function getHeading(): string|Htmlable|null
    {
        return auth()->user()?->role === TrainingRole::Sme
            ? 'Progres peserta per batch'
            : 'Progres pelatihan per departemen';
    }

    public function getDescription(): string|Htmlable|null
    {
        return auth()->user()?->role === TrainingRole::Sme
            ? 'Distribusi kelulusan post-test pada batch aktif yang Anda dampingi.'
            : 'Perbandingan peserta lulus, dalam proses, dan terlambat pada batch aktif.';
    }

    public function getEmptyStateHeading(): string|Htmlable
    {
        return 'Belum ada data progres';
    }

    public function getEmptyStateDescription(): string|Htmlable|null
    {
        return 'Grafik akan muncul otomatis setelah peserta ditugaskan ke batch training aktif.';
    }

    public function getEmptyStateIcon(): string|BackedEnum|Htmlable
    {
        return Heroicon::OutlinedChartBar;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $user = auth()->user();
        $isSme = $user?->role === TrainingRole::Sme;

        $assignments = TrainingAssignment::query()
            ->whereHas('trainingBatch', fn ($q) => $q->whereNull('archived_at'))
            ->whereHas('member', fn ($q) => $q->whereNull('deactivated_at'))
            ->when($isSme, fn ($q) => $q->where('sme_id', $user->id))
            ->with([
                'member:id,department_id',
                'member.department:id,name',
                'trainingBatch:id,title,scheduled_on,post_test_due_on,post_test_by_module,pass_score',
                'trainingBatch.modules:id,training_batch_id,title,position',
                'latestAttempt',
                'moduleAttempts',
            ])
            ->get();

        if ($assignments->isEmpty()) {
            return [];
        }

        /** @var array<string, array{label: string, passed: int, progress: int, scheduled: int, overdue: int, total: int}> $buckets */
        $buckets = [];

        foreach ($assignments as $assignment) {
            $batch = $assignment->trainingBatch;
            $key = $isSme ? $batch->id : ($assignment->member->department_id ?? 0);
            $label = $isSme
                ? Str::limit($batch->title, 26).' #'.$batch->id
                : ($assignment->member?->department?->name ?? 'Tanpa departemen');

            $buckets[$key] ??= ['label' => $label, 'passed' => 0, 'progress' => 0, 'scheduled' => 0, 'overdue' => 0, 'total' => 0];
            $status = $batch->isUpcoming() ? 'scheduled' : $assignment->postTestStatus($batch);

            match ($status) {
                'passed' => $buckets[$key]['passed']++,
                'scheduled' => $buckets[$key]['scheduled']++,
                'overdue' => $buckets[$key]['overdue']++,
                default => $buckets[$key]['progress']++,
            };
            $buckets[$key]['total']++;
        }

        uasort($buckets, fn (array $a, array $b): int => $b['total'] <=> $a['total']);
        $buckets = array_slice($buckets, 0, $isSme ? 6 : 8, true);

        return [
            'labels' => array_column($buckets, 'label'),
            'datasets' => [
                [
                    'label' => 'Lulus post-test',
                    'data' => array_column($buckets, 'passed'),
                    'backgroundColor' => '#00579B',
                    'borderRadius' => 5,
                    'barThickness' => 18,
                ],
                [
                    'label' => 'Dalam proses',
                    'data' => array_column($buckets, 'progress'),
                    'backgroundColor' => '#93C5FD',
                    'borderRadius' => 5,
                    'barThickness' => 18,
                ],
                [
                    'label' => 'Terjadwal',
                    'data' => array_column($buckets, 'scheduled'),
                    'backgroundColor' => '#94A3B8',
                    'borderRadius' => 5,
                    'barThickness' => 18,
                ],
                [
                    'label' => 'Terlambat',
                    'data' => array_column($buckets, 'overdue'),
                    'backgroundColor' => '#E11D48',
                    'borderRadius' => 5,
                    'barThickness' => 18,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function getOptions(): ?array
    {
        return [
            'indexAxis' => 'y',
            'maintainAspectRatio' => false,
            'plugins' => [
                'legend' => [
                    'position' => 'bottom',
                    'labels' => [
                        'boxWidth' => 10,
                        'boxHeight' => 10,
                        'usePointStyle' => true,
                        'pointStyle' => 'circle',
                        'padding' => 16,
                    ],
                ],
            ],
            'scales' => [
                'x' => [
                    'stacked' => true,
                    'beginAtZero' => true,
                    'ticks' => [
                        'precision' => 0,
                    ],
                    'grid' => [
                        'color' => 'rgba(148, 163, 184, 0.16)',
                    ],
                ],
                'y' => [
                    'stacked' => true,
                    'grid' => [
                        'display' => false,
                    ],
                ],
            ],
        ];
    }
}
