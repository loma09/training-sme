<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Filament\Widgets\EmployeeDirectoryStats;
use App\Models\User;
use App\Services\EmployeeDirectoryWorkbook;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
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
                ->modalSubmitActionLabel('Simpan perubahan')
                ->modifyWizardUsing(fn (Wizard $wizard): Wizard => $wizard->key('employee-import')
                    ->nextAction(fn (Action $action): Action => $action->label('Periksa perubahan')))
                ->steps([
                    Step::make('Unggah Excel')->schema([
                        FileUpload::make('workbook')
                            ->label('File Excel')
                            ->required()
                            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                            ->maxSize(5120)
                            ->storeFiles(false)
                            ->previewable(false)
                            ->helperText('Gunakan template master karyawan. Untuk akun yang sudah ada, sel kosong mempertahankan data sebelumnya. Saat departemen berubah, tim dan jabatan lama dilepas kecuali penggantinya diisi.'),
                    ])->afterValidation(function (Get $get, Set $set): void {
                        Gate::authorize('create', User::class);
                        $set('previewToken', null);

                        try {
                            $path = $this->workbookPath(collect($get('workbook'))->first());
                            $changes = app(EmployeeDirectoryWorkbook::class)->preview($path);
                            $set('employeeChanges', $changes);
                            $set('previewToken', Crypt::encrypt([
                                'file' => hash_file('sha256', $path),
                                'actor' => auth()->id(),
                                'changes' => $changes,
                            ]));
                        } catch (InvalidArgumentException|OpenSpoutException $exception) {
                            $this->reportImportFailure($exception);

                            throw new Halt;
                        }
                    }),
                    Step::make('Pratinjau')->schema([
                        Hidden::make('previewToken')->required(),
                        TextEntry::make('employeeChangesPreview')
                            ->label('Karyawan yang akan berubah')
                            ->state(fn (Get $get): array => $get('employeeChanges') ?? [])
                            ->placeholder('Tidak ada perubahan dari file ini.')
                            ->bulleted(),
                    ]),
                ])
                ->action(function (array $data, Action $action, EmployeeDirectoryWorkbook $workbook): void {
                    Gate::authorize('create', User::class);

                    try {
                        $path = $this->workbookPath($data['workbook'] ?? null);
                        $preview = Crypt::decrypt($data['previewToken'] ?? '');
                        if ($preview['actor'] !== auth()->id() || $preview['file'] !== hash_file('sha256', $path)) {
                            throw new InvalidArgumentException('File atau sesi berubah. Ulangi pratinjau sebelum menyimpan.');
                        }

                        $count = $workbook->import($path, $preview['changes']);
                    } catch (DecryptException) {
                        Notification::make()->danger()->title('Ulangi pratinjau sebelum menyimpan.')->send();
                        $action->halt();
                    } catch (InvalidArgumentException|OpenSpoutException $exception) {
                        $this->reportImportFailure($exception);
                        $action->halt();
                    }

                    Notification::make()->success()->title("$count data karyawan diperbarui")->send();
                }),
            CreateAction::make()->label('Tambah karyawan')
                ->using(fn (array $data, Action $action): User => UserResource::saveEmployee($data, $action)),
        ];
    }

    private function workbookPath(mixed $file): string
    {
        if (! $file instanceof TemporaryUploadedFile || strtolower($file->getClientOriginalExtension()) !== 'xlsx' || $file->getSize() > 5 * 1024 * 1024) {
            throw new InvalidArgumentException('Pilih file Excel .xlsx yang valid dengan ukuran maksimal 5 MB.');
        }

        return $file->getRealPath();
    }

    private function reportImportFailure(InvalidArgumentException|OpenSpoutException $exception): void
    {
        if ($exception instanceof OpenSpoutException) {
            report($exception);
            Notification::make()->danger()->title('File Excel tidak dapat dibaca')->send();

            return;
        }

        Notification::make()->danger()->title('Impor belum berhasil')->body($exception->getMessage())->send();
    }
}
