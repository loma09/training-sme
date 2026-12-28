<?php

namespace App\Filament\Resources;

use App\Enums\TrainingRole;
use App\Filament\Actions\ManageEmployees;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Department;
use App\Models\Position;
use App\Models\Team;
use App\Models\User;
use App\Services\TrainingFollowUp;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'karyawan';

    protected static ?string $modelLabel = 'Karyawan';

    protected static ?string $pluralModelLabel = 'Karyawan';

    protected static string|UnitEnum|null $navigationGroup = 'Master data';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identitas dan akun')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label('Nama')->trim()->required()->maxLength(150),
                TextInput::make('employee_number')->label('NIK')->trim()->maxLength(50)->unique(ignoreRecord: true),
                Toggle::make('create_login')->label('Buat akun login')->default(true)->live()
                    ->visible(fn (?User $record): bool => $record === null)
                    ->dehydrated(false)
                    ->helperText('Matikan untuk menyimpan profil karyawan tanpa akses masuk.')
                    ->columnSpanFull(),
                TextInput::make('email')->label('Email')->trim()->email()->maxLength(255)->unique(ignoreRecord: true)
                    ->live(onBlur: true)
                    ->visible(fn (Get $get, ?User $record): bool => $record !== null || $get('create_login'))
                    ->required(fn (Get $get, ?User $record): bool => $record === null ? (bool) $get('create_login') : $record->hasLoginAccount())
                    ->helperText(fn (?User $record): ?string => $record && ! $record->hasLoginAccount()
                        ? 'Isi email dan kata sandi awal jika profil ini perlu akun login.' : null),
                Select::make('role')
                    ->label('Peran akun')->default(TrainingRole::Member->value)->required()
                    ->options(fn (?User $record): array => self::roleOptions($record))
                    ->disabled(fn (?User $record): bool => $record?->getKey() === auth()->id())
                    ->rule(fn (?User $record) => Rule::in(array_keys(self::roleOptions($record)))),
                TextInput::make('whatsapp_number')->label('Nomor WhatsApp')->tel()->trim()
                    ->maxLength(17)->rule('regex:/^\+?[0-9]{8,16}$/D')
                    ->helperText('Kontak koordinasi HR (opsional; notifikasi otomatis dikirim lewat email & Web Push).'),
                TextInput::make('password')
                    ->label('Kata sandi')->password()->revealable()->minLength(12)->maxLength(72)
                    ->visible(fn (Get $get, ?User $record): bool => $record !== null || $get('create_login'))
                    ->required(fn (Get $get, ?User $record): bool => $record === null ? (bool) $get('create_login') : (! $record->hasLoginAccount() && filled($get('email'))))
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText('Minimal 12 karakter. Member, HR, SME, dan Atasan wajib mengganti kata sandi awal saat masuk. Biarkan kosong saat edit jika kata sandi tidak berubah.')
                    ->columnSpanFull(),
            ]),
            Section::make('Organisasi')->columns(2)->columnSpanFull()->schema([
                Select::make('department_id')
                    ->label('Departemen')->searchable()->preload()
                    ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->createOptionForm([
                        TextInput::make('name')->label('Nama departemen')->trim()->required()->maxLength(150)->unique(table: Department::class, ignoreRecord: false),
                    ])
                    ->createOptionUsing(function (array $data): int {
                        Gate::authorize('create', Department::class);

                        return Department::create(['name' => $data['name']])->id;
                    })
                    ->exists('departments', 'id')->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('team_id', null);
                        $set('position_id', null);
                    }),
                Select::make('position_id')
                    ->label('Jabatan')->searchable()->preload()->live()
                    ->disabled(fn (Get $get): bool => blank($get('department_id')))
                    ->dehydrated()
                    ->createOptionForm(fn (Get $get) => [
                        self::unitName('Nama jabatan', Position::class, $get('department_id')),
                        Select::make('reports_to_id')->label('Jabatan atasan')->searchable()
                            ->options(fn () => Position::with('department')->orderBy('name')->get()
                                ->mapWithKeys(fn (Position $job) => [$job->id => $job->name.' · '.$job->department->name])),
                    ])
                    ->createOptionUsing(fn (Get $get, array $data, Action $action) => PositionResource::savePosition([
                        'department_id' => $get('department_id'), 'name' => $data['name'], 'reports_to_id' => $data['reports_to_id'] ?? null,
                    ], $action)->id)
                    ->options(fn (Get $get): array => Position::query()->where('department_id', $get('department_id'))->orderBy('name')->pluck('name', 'id')->all())
                    ->rule(fn (Get $get) => Rule::exists('positions', 'id')->where('department_id', $get('department_id'))),
                Select::make('team_id')
                    ->label('Tim')->searchable()
                    ->disabled(fn (Get $get): bool => blank($get('department_id')))
                    ->dehydrated()
                    ->createOptionForm(fn (Get $get) => [
                        self::unitName('Nama tim', Team::class, $get('department_id')),
                    ])
                    ->createOptionUsing(fn (Get $get, array $data, Action $action) => TeamResource::createTeam([
                        'department_id' => $get('department_id'), 'name' => $data['name'],
                    ], $action)->id)
                    ->options(fn (Get $get): array => Team::query()->where('department_id', $get('department_id'))->orderBy('name')->pluck('name', 'id')->all())
                    ->rule(fn (Get $get) => Rule::exists('teams', 'id')->where('department_id', $get('department_id'))),
                Select::make('manager_id')
                    ->label('Atasan langsung')->searchable()
                    ->options(fn (Get $get, ?User $record): array => self::managerOptions($get('position_id'), $record))
                    ->helperText('Kandidat dari jabatan atasan muncul di bagian Rekomendasi. Pilih orang yang benar-benar membawahi karyawan ini.')
                    ->rule(Rule::exists('users', 'id')->where('role', TrainingRole::Manager->value))
                    ->columnSpanFull(),
            ]),
        ]);
    }

    private static function unitName(string $label, string $model, mixed $departmentId): TextInput
    {
        return TextInput::make('name')->label($label)->trim()->required()->maxLength(150)
            ->unique(table: $model, ignoreRecord: false,
                modifyRuleUsing: fn ($rule) => $rule->where('department_id', $departmentId));
    }

    private static function managerOptions(mixed $positionId, ?User $record): array
    {
        $parentPosition = Position::query()->whereKey($positionId)->value('reports_to_id');
        $managers = User::query()->with('position')
            ->where('role', TrainingRole::Manager->value)
            ->whereNotNull('email')->whereNotNull('password')
            ->where(fn ($query) => $query->whereNull('deactivated_at')
                ->when($record?->manager_id, fn ($query, $id) => $query->orWhere('id', $id)))
            ->when($record, fn ($query) => $query->whereKeyNot($record->id))
            ->orderBy('name')->get();

        $groups = [];
        foreach ($managers as $manager) {
            $group = match (true) {
                $manager->deactivated_at !== null => 'Atasan tersimpan (nonaktif)',
                $parentPosition !== null && $manager->position_id === $parentPosition => 'Rekomendasi dari hirarki jabatan',
                default => 'Atasan lain',
            };
            $position = $manager->position ? ' · '.$manager->position->name : '';
            $groups[$group][$manager->id] = "$manager->name$position ($manager->email)";
        }

        return array_filter([
            'Rekomendasi dari hirarki jabatan' => $groups['Rekomendasi dari hirarki jabatan'] ?? [],
            'Atasan lain' => $groups['Atasan lain'] ?? [],
            'Atasan tersimpan (nonaktif)' => $groups['Atasan tersimpan (nonaktif)'] ?? [],
        ]);
    }

    private static function roleOptions(?User $record): array
    {
        $options = [];

        foreach (TrainingRole::cases() as $role) {
            if (Gate::allows('assignRole', [User::class, $role]) || $record?->role === $role) {
                $options[$role->value] = $role->label();
            }
        }

        return $options;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->recordTitleAttribute('name')
            ->defaultGroup(Group::make('department.name')->label('Departemen')
                ->getTitleFromRecordUsing(fn (User $record): string => $record->department?->name ?? 'Tanpa departemen')
                ->titlePrefixedWithLabel(false)->collapsible())
            ->columns([
                TextColumn::make('name')->label('Nama')->toggleable()->description(fn (User $record): ?string => $record->email)
                    ->searchable(['name', 'email'])->sortable(),
                TextColumn::make('employee_number')->label('NIK')->toggleable()->searchable()->placeholder('—'),
                TextColumn::make('role')->label('Peran')->toggleable()->badge()->placeholder('—')
                    ->state(fn (User $record): ?string => $record->hasLoginAccount() ? $record->role->label() : null),
                TextColumn::make('department.name')->label('Departemen')->toggleable()->placeholder('—'),
                TextColumn::make('position.name')->label('Jabatan')->toggleable()->placeholder('Belum diisi'),
                TextColumn::make('team.name')->label('Tim')->toggleable()->placeholder('—'),
                TextColumn::make('manager.name')->label('Atasan')->toggleable()->placeholder('—'),
                TextColumn::make('whatsapp_number')->label('WhatsApp')->placeholder('—')->toggleable(),
                TextColumn::make('account_status')->label('Status akun')->toggleable()
                    ->state(fn (User $record): string => ! $record->hasLoginAccount()
                        ? ($record->deactivated_at === null ? 'Tanpa akun' : 'Diarsipkan')
                        : ($record->deactivated_at === null ? 'Aktif' : 'Nonaktif').($record->two_factor_secret ? ' · 2FA' : '')),
            ])
            ->searchPlaceholder('Cari nama, NIK, atau email')
            ->filters([
                SelectFilter::make('department')->label('Departemen')->relationship('department', 'name'),
                SelectFilter::make('position')->label('Jabatan')->searchable()
                    ->options(fn () => Position::with('department')->orderBy('name')->get()
                        ->mapWithKeys(fn (Position $position) => [$position->id => $position->department->name.' · '.$position->name]))
                    ->attribute('position_id'),
                SelectFilter::make('team')->label('Tim')->searchable()
                    ->options(fn () => Team::with('department')->orderBy('name')->get()
                        ->mapWithKeys(fn (Team $team) => [$team->id => $team->department->name.' · '.$team->name]))
                    ->attribute('team_id'),
                SelectFilter::make('active')->label('Status akun')->options(['1' => 'Aktif', '0' => 'Nonaktif', 'profile' => 'Tanpa akun', 'archived' => 'Diarsipkan'])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        '1' => $query->whereNull('deactivated_at')->whereNotNull('email'),
                        '0' => $query->whereNotNull('deactivated_at')->whereNotNull('email'),
                        'profile' => $query->whereNull('email')->whereNull('deactivated_at'),
                        'archived' => $query->whereNull('email')->whereNotNull('deactivated_at'),
                        default => $query,
                    }),
                SelectFilter::make('directoryStatus')->label('Kelengkapan data')
                    ->options(['manager' => 'Tanpa atasan', 'position' => 'Tanpa jabatan', 'whatsapp' => 'Tanpa WhatsApp'])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'manager' => $query->whereNull('manager_id'),
                        'position' => $query->whereNull('position_id'),
                        'whatsapp' => $query->whereNull('whatsapp_number'),
                        default => $query,
                    }),
            ], layout: FiltersLayout::AboveContent)->filtersFormColumns(3)
            ->recordActions([
                ManageEmployees::make('directReports')->label('Bawahan')
                    ->visible(fn (User $record) => $record->role === TrainingRole::Manager && ! $record->deactivated_at && $record->hasLoginAccount()),
                Action::make('toggleActive')
                    ->label(fn (User $record): string => match (true) {
                        $record->hasLoginAccount() => $record->deactivated_at === null ? 'Nonaktifkan' : 'Aktifkan kembali',
                        $record->deactivated_at === null => 'Arsipkan profil',
                        default => 'Pulihkan profil',
                    })
                    ->color(fn (User $record): string => $record->deactivated_at === null ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->authorize(fn (User $record): bool => Gate::allows('update', $record) && $record->getKey() !== auth()->id())
                    ->action(function (User $record): void {
                        DB::transaction(function () use ($record): void {
                            $employee = User::query()->lockForUpdate()->findOrFail($record->getKey());
                            Gate::authorize('update', $employee);
                            abort_if($employee->getKey() === auth()->id(), 403);
                            if (($employee->deactivated_at === null) !== ($record->deactivated_at === null)) {
                                return;
                            }
                            $employee->deactivated_at = $employee->deactivated_at === null ? now() : null;
                            $employee->save();

                            if ($employee->deactivated_at !== null && $employee->hasLoginAccount() && config('session.driver') === 'database') {
                                DB::table(config('session.table', 'sessions'))->where('user_id', $employee->getKey())->delete();
                            }
                        });
                    }),
                Action::make('resetTwoFactor')
                    ->label('Reset 2FA')
                    ->color('warning')
                    ->visible(fn (User $record): bool => $record->two_factor_secret !== null)
                    ->authorize(fn (User $record): bool => Gate::allows('update', $record) && $record->getKey() !== auth()->id())
                    ->requiresConfirmation()
                    ->modalHeading('Reset verifikasi dua langkah (2FA)')
                    ->modalDescription('Gunakan hanya jika perangkat Google Authenticator pengguna hilang atau tidak bisa diakses. Sesi login aktif pengguna juga akan diputus.')
                    ->schema([
                        Textarea::make('reason')->label('Alasan reset 2FA')->required()->maxLength(500),
                    ])
                    ->action(function (User $record, array $data): void {
                        DB::transaction(function () use ($record, $data): void {
                            $employee = User::query()->lockForUpdate()->findOrFail($record->getKey());
                            Gate::authorize('update', $employee);
                            abort_if($employee->getKey() === auth()->id(), 403);
                            if ($employee->two_factor_secret === null) {
                                return;
                            }

                            $employee->two_factor_secret = null;
                            $employee->two_factor_counter = null;
                            $employee->two_factor_recovery_codes = null;
                            $employee->save();

                            if (config('session.driver') === 'database') {
                                DB::table(config('session.table', 'sessions'))->where('user_id', $employee->getKey())->delete();
                            }

                            TrainingFollowUp::audit('User', $employee->id, '2fa_reset', ['reason' => trim($data['reason'])]);

                            DB::afterCommit(function () use ($employee): void {
                                TrainingFollowUp::notice(
                                    $employee,
                                    'Verifikasi dua langkah direset',
                                    'Super Admin mereset verifikasi dua langkah (2FA) akun Training SME Anda. Silakan masuk kembali dan aktifkan ulang 2FA di '.route('member.two-factor'),
                                    route('member.two-factor', absolute: false),
                                );
                            });
                        });

                        Notification::make()->success()->title('2FA pengguna berhasil direset')->send();
                    }),
                EditAction::make()->label('Edit karyawan')
                    ->using(fn (User $record, array $data, Action $action): User => self::saveEmployee($data, $action, $record)),
                DeleteAction::make()->label('Hapus profil')->authorize('delete')
                    ->using(fn (User $record): bool => DB::transaction(function () use ($record): bool {
                        $employee = User::query()->lockForUpdate()->findOrFail($record->id);
                        Gate::authorize('delete', $employee);

                        return (bool) $employee->delete();
                    })),
            ]);
    }

    public static function saveEmployee(array $data, Action $action, ?User $record = null): User
    {
        return DB::transaction(function () use ($data, $action, $record): User {
            $employees = User::query()
                ->where('role', TrainingRole::Manager->value)
                ->when($record, fn ($query) => $query->orWhere('id', $record->getKey()))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($record === null) {
                Gate::authorize('create', User::class);
                $employee = new User;
            } else {
                $employee = $employees->get($record->getKey()) ?? abort(404);
                Gate::authorize('update', $employee);
            }

            $role = isset($data['role']) ? TrainingRole::from($data['role']) : $employee->role;
            if ($employee->role !== $role) {
                abort_if($employee->getKey() === auth()->id(), 403);
                Gate::authorize('assignRole', [User::class, $role]);

                if ($employee->role === TrainingRole::Manager && User::query()->where('manager_id', $employee->id)->exists()) {
                    self::invalid($action, 'role', 'Pindahkan karyawan ke atasan lain sebelum mengganti peran ini.');
                }
            }

            $managerId = filled($data['manager_id'] ?? null) ? (int) $data['manager_id'] : null;
            if ($managerId !== null && $managerId !== $employee->manager_id && ($employees->get($managerId)?->deactivated_at !== null || ! $employees->get($managerId)?->hasLoginAccount())) {
                self::invalid($action, 'manager_id', 'Pilih akun Atasan yang aktif.');
            }
            self::validateManagerChain($employee, $managerId, $employees, $action, 'manager_id');

            if (filled($data['team_id'] ?? null)) {
                $team = Team::query()->lockForUpdate()->find($data['team_id']);
                if ($team === null || (int) $team->department_id !== (int) ($data['department_id'] ?? 0)) {
                    self::invalid($action, 'team_id', 'Tim harus berasal dari departemen yang dipilih.');
                }
            } else {
                $data['team_id'] = null;
            }

            if (filled($data['position_id'] ?? null)) {
                $position = Position::query()->lockForUpdate()->find($data['position_id']);
                if ($position === null || (int) $position->department_id !== (int) ($data['department_id'] ?? 0)) {
                    self::invalid($action, 'position_id', 'Jabatan harus berasal dari departemen yang dipilih.');
                }
            } else {
                $data['position_id'] = null;
            }

            if (! $employee->hasLoginAccount() && filled($data['email'] ?? null) !== filled($data['password'] ?? null)) {
                self::invalid($action, filled($data['email'] ?? null) ? 'password' : 'email', 'Isi email dan kata sandi awal untuk membuat akun login.');
            }

            $employee->fill(Arr::except($data, ['role', 'manager_id', 'password']));
            $employee->manager_id = $managerId;
            $employee->role = $role;
            if (filled($data['password'] ?? null)) {
                if (strlen($data['password']) > 72) {
                    self::invalid($action, 'password', 'Kata sandi maksimal 72 byte.');
                }

                $employee->setEmployeePassword($data['password']);
            }
            $employee->save();

            return $employee;
        }, attempts: 3);
    }

    public static function validateManagerChain(User $employee, ?int $managerId, Collection $employees, Action $action, string $field): void
    {
        $visited = $employee->exists ? [$employee->id => true] : [];
        for ($parent = $managerId; $parent !== null;) {
            $manager = $employees->get($parent);
            if (isset($visited[$parent]) || $manager?->role !== TrainingRole::Manager) {
                self::invalid($action, $field, 'Pilih akun Atasan yang tidak membentuk hubungan atasan melingkar.');
            }

            $visited[$parent] = true;
            $parent = $manager->manager_id;
        }
    }

    private static function invalid(Action $action, string $field, string $message): never
    {
        throw ValidationException::withMessages(["mountedActions.{$action->getNestingIndex()}.data.$field" => $message]);
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::route('/')];
    }
}
