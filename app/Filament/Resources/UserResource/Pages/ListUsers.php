<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Filament\Widgets\EmployeeDirectoryStats;
use App\Models\User;
use App\Services\EmployeeDirectoryWorkbook;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use OpenSpout\Common\Exception\OpenSpoutException;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function getSubheading(): ?string
    {
        return 'Direktori karyawan, jabatan, dan atasan langsung.';
    }

    protected function getHeaderWidgets(): array
    {
        return [EmployeeDirectoryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadEmployeeTemplate')
                ->label('Unduh template Excel')
                ->authorize(fn (): bool => Gate::allows('create', User::class))
                ->url(fn (): string => route('admin.users.template')),
            Action::make('importEmployees')
                ->label('Impor Excel')
                ->authorize(fn (): bool => Gate::allows('create', User::class))
                ->schema([
                    FileUpload::make('workbook')
                        ->label('File Excel')
                        ->required()
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->maxSize(5120)
                        ->storeFiles(false)
                        ->previewable(false)
                        ->helperText('Gunakan template master karyawan. Kolom peran: member, sme, hr_admin, manager, atau super_admin.'),
                ])
                ->action(function (array $data, Action $action, EmployeeDirectoryWorkbook $workbook): void {
                    Gate::authorize('create', User::class);
                    $file = $data['workbook'];

                    try {
                        if (! $file instanceof TemporaryUploadedFile || strtolower($file->getClientOriginalExtension()) !== 'xlsx') {
                            throw new InvalidArgumentException('Pilih file Excel .xlsx yang valid.');
                        }

                        $count = $workbook->import($file->getRealPath());
                    } catch (InvalidArgumentException $exception) {
                        Notification::make()->danger()->title('Impor belum berhasil')->body($exception->getMessage())->send();
                        $action->halt();
                    } catch (OpenSpoutException $exception) {
                        report($exception);
                        Notification::make()->danger()->title('File Excel tidak dapat dibaca')->send();
                        $action->halt();
                    }

                    Notification::make()->success()->title("$count data karyawan diperbarui")->send();
                }),
            CreateAction::make()->label('Tambah karyawan')
                ->using(fn (array $data, Action $action): User => UserResource::saveEmployee($data, $action)),
        ];
    }
}
