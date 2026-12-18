<?php

use App\Services\TrainingBackup;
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

Schedule::command('training:backup')->dailyAt('02:00')->timezone('Asia/Jakarta')
    ->withoutOverlapping(30)
    ->when(fn (): bool => in_array(config('database.default'), ['mysql', 'mariadb'], true));
