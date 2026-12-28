<?php

use App\Models\User;
use App\Services\TrainingBackup;
use App\Services\TrainingFollowUp;
use App\Services\TrainingPushReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('training:backup', function (TrainingBackup $backup): void {
    $backup->create();
    $this->info('Backup training selesai.');
})->purpose('Cadangkan database dan materi Training SME');

Artisan::command('training:push-reminders', function (TrainingPushReminders $reminders): void {
    $reminders->send();
})->purpose('Kirim pengingat materi, post-test, dan sosialisasi ke perangkat peserta');

Schedule::command('training:push-reminders')->everyFiveMinutes()->withoutOverlapping(15);

Artisan::command('training:reminders', function (): void {
    TrainingFollowUp::remind();
})->purpose('Ingatkan atasan tentang evaluasi perilaku');

Artisan::command('training:reset-2fa {email} {--reason=Pemulihan akun melalui konsol server}', function (string $email): int {
    $user = User::query()->where('email', $email)->first();
    if ($user === null) {
        $this->error("Akun {$email} tidak ditemukan.");

        return 1;
    }

    if ($user->two_factor_secret === null) {
        $this->warn("Akun {$email} tidak mengaktifkan 2FA.");

        return 0;
    }

    DB::transaction(function () use ($user): void {
        $locked = User::query()->lockForUpdate()->findOrFail($user->id);
        $locked->two_factor_secret = null;
        $locked->two_factor_counter = null;
        $locked->two_factor_recovery_codes = null;
        $locked->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $locked->id)->delete();
        }

        TrainingFollowUp::audit('User', $locked->id, '2fa_reset', ['reason' => (string) $this->option('reason'), 'via' => 'console']);
    });

    $this->info("2FA untuk {$email} berhasil direset.");

    return 0;
})->purpose('Reset 2FA akun admin jika perangkat autentikator hilang');
Schedule::command('training:reminders')->hourly()->timezone('Asia/Jakarta')->between('08:00', '17:00')->withoutOverlapping();

Schedule::command('training:backup')->dailyAt('02:00')->timezone('Asia/Jakarta')
    ->withoutOverlapping(30)
    ->when(fn (): bool => in_array(config('database.default'), ['mysql', 'mariadb'], true));
