<?php

namespace App\Filament\Pages;

use App\Enums\TrainingRole;
use App\Services\TrainingBackup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class TrainingBackups extends Page
{
    protected static ?string $slug = 'backup';

    protected static ?string $title = 'Backup';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected string $view = 'filament.pages.training-backups';

    public static function canAccess(): bool
    {
        $user = auth('web')->user();

        return $user?->role === TrainingRole::SuperAdmin && $user->deactivated_at === null;
    }

    public function latestBackup(): ?string
    {
        $path = app(TrainingBackup::class)->path();
        clearstatcache(true, $path);

        return is_file($path) ? Carbon::createFromTimestamp(filemtime($path), 'Asia/Jakarta')->format('d/m/Y H:i').' WIB' : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createBackup')
                ->label('Buat backup sekarang')
                ->authorize(fn (): bool => static::canAccess())
                ->requiresConfirmation()
                ->modalDescription('Simpan salinan database dan file materi ke satu arsip ZIP. Enam arsip sebelumnya dapat disimpan bersama backup terbaru.')
                ->action(function (TrainingBackup $backup): void {
                    abort_unless(static::canAccess(), 403);

                    try {
                        $backup->create();
                    } catch (Throwable $exception) {
                        report($exception);
                        Notification::make()->danger()->title('Backup gagal dibuat')->send();

                        return;
                    }

                    Notification::make()->success()->title('Backup selesai dibuat')->send();
                }),
            Action::make('downloadBackup')
                ->label('Unduh backup terbaru')
                ->authorize(fn (): bool => static::canAccess())
                ->visible(fn (): bool => $this->latestBackup() !== null)
                ->url(fn (): string => route('admin.backups.download')),
        ];
    }

    public static function download(TrainingBackup $backup): BinaryFileResponse
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(is_file($backup->path()), 404);

        return response()->download($backup->path(), 'training-sme-backup.zip', ['Cache-Control' => 'private, no-store']);
    }
}
