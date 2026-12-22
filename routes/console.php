<?php

use App\Services\TrainingBackup;
use App\Services\TrainingFollowUp;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('training:backup', function (TrainingBackup $backup): void {
    $backup->create();
    $this->info('Backup training selesai.');
})->purpose('Cadangkan database dan materi Training SME');

Artisan::command('training:reminders', function (): void {
    TrainingFollowUp::remind();
})->purpose('Ingatkan atasan tentang evaluasi perilaku');
Schedule::command('training:reminders')->hourly()->timezone('Asia/Jakarta')->between('08:00', '17:00')->withoutOverlapping();

Schedule::command('training:backup')->dailyAt('02:00')->timezone('Asia/Jakarta')
    ->withoutOverlapping(30)
    ->when(fn (): bool => in_array(config('database.default'), ['mysql', 'mariadb'], true));
