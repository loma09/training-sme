<?php

namespace App\Filament\Resources;

use App\Enums\TrainingRole;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Department;
use App\Models\Position;
use App\Models\Team;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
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
            Section::make('Akun')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label('Nama')->trim()->required()->maxLength(150),
                TextInput::make('employee_number')->label('NIK')->trim()->maxLength(50)->unique(ignoreRecord: true),
                TextInput::make('email')->label('Email')->trim()->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                Select::make('role')
                    ->label('Peran')->default(TrainingRole::Member->value)->required()
                    ->options(fn (?User $record): array => self::roleOptions($record))
                    ->disabled(fn (?User $record): bool => $record?->getKey() === auth()->id())
                    ->rule(fn (?User $record) => Rule::in(array_keys(self::roleOptions($record)))),
                TextInput::make('whatsapp_number')->label('Nomor WhatsApp')->tel()->trim()
                    ->maxLength(17)->rule('regex:/^\+?[0-9]{8,16}$/D')
                    ->helperText('Gunakan angka, dengan awalan + jika memakai kode negara.'),
                TextInput::make('password')
                    ->label('Kata sandi')->password()->revealable()->minLength(12)->maxLength(72)
                    ->required(fn (?User $record): bool => $record === null)
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText('Minimal 12 karakter. Member, HR, SME, dan Atasan wajib mengganti kata sandi awal saat masuk. Biarkan kosong saat edit jika kata sandi tidak berubah.')
                    ->columnSpanFull(),
            ]),
            Section::make('Organisasi')->columns(2)->columnSpanFull()->schema([
                Select::make('department_id')
                    ->label('Departemen')->searchable()
                    ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->exists('departments', 'id')->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('team_id', null);
                        $set('position_id', null);
                    }),
                Select::make('position_id')
                    ->label('Jabatan')->searchable()
                    ->disabled(fn (Get $get): bool => blank($get('department_id')))
                    ->dehydrated()
                    ->options(fn (Get $get): array => Position::query()->where('department_id', $get('department_id'))->orderBy('name')->pluck('name', 'id')->all())
                    ->rule(fn (Get $get) => Rule::exists('positions', 'id')->where('department_id', $get('department_id'))),
                Select::make('team_id')
                    ->label('Tim')->searchable()
                    ->disabled(fn (Get $get): bool => blank($get('department_id')))
                    ->dehydrated()
                    ->options(fn (Get $get): array => Team::query()->where('department_id', $get('department_id'))->orderBy('name')->pluck('name', 'id')->all())
                    ->rule(fn (Get $get) => Rule::exists('teams', 'id')->where('department_id', $get('department_id'))),
                Select::make('manager_id')
                    ->label('Atasan langsung')->searchable()
                    ->options(fn (?User $record): array => User::query()
                        ->where('role', TrainingRole::Manager->value)
                        ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                        ->orderBy('name')
                        ->get(['id', 'name', 'email'])
                        ->mapWithKeys(fn (User $user): array => [$user->id => "$user->name ($user->email)"])
                        ->all())
                    ->rule(Rule::exists('users', 'id')->where('role', TrainingRole::Manager->value))
                    ->columnSpanFull(),
            ]),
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
            ->columns([
                TextColumn::make('name')->label('Nama')->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])->sortable(),
                TextColumn::make('employee_number')->label('NIK')->searchable()->placeholder('—'),
                TextColumn::make('role')->label('Peran')->badge()->formatStateUsing(fn (TrainingRole $state): string => $state->label()),
                TextColumn::make('department.name')->label('Departemen')->placeholder('—'),
                TextColumn::make('position.name')->label('Jabatan')->placeholder('Belum diisi'),
                TextColumn::make('team.name')->label('Tim')->placeholder('—'),
                TextColumn::make('manager.name')->label('Atasan')->placeholder('—'),
                TextColumn::make('whatsapp_number')->label('WhatsApp')->placeholder('—')->toggleable(),
                TextColumn::make('deactivated_at')->label('Dinonaktifkan')->dateTime('d M Y')->timezone('Asia/Jakarta')->placeholder('Aktif'),
            ])
            ->searchPlaceholder('Cari nama, NIK, atau email')
            ->filters([
                SelectFilter::make('department')->label('Departemen')->relationship('department', 'name'),
                SelectFilter::make('active')->label('Status akun')->options(['1' => 'Aktif', '0' => 'Nonaktif'])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        '1' => $query->whereNull('deactivated_at'),
                        '0' => $query->whereNotNull('deactivated_at'),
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
                Action::make('toggleActive')
                    ->label(fn (User $record): string => $record->deactivated_at === null ? 'Nonaktifkan' : 'Aktifkan kembali')
                    ->color(fn (User $record): string => $record->deactivated_at === null ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->authorize(fn (User $record): bool => Gate::allows('update', $record) && $record->getKey() !== auth()->id())
                    ->action(function (User $record): void {
                        Gate::authorize('update', $record);
                        abort_if($record->getKey() === auth()->id(), 403);

                        $record->deactivated_at = $record->deactivated_at === null ? now() : null;
                        $record->save();

                        if ($record->deactivated_at !== null && config('session.driver') === 'database') {
                            DB::table(config('session.table', 'sessions'))->where('user_id', $record->getKey())->delete();
                        }
                    }),
                EditAction::make()->label('Edit karyawan')
                    ->using(fn (User $record, array $data, Action $action): User => self::saveEmployee($data, $action, $record)),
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
            $visited = $employee->exists ? [$employee->id => true] : [];
            for ($parent = $managerId; $parent !== null;) {
                $manager = $employees->get($parent);
                if (isset($visited[$parent]) || $manager?->role !== TrainingRole::Manager) {
                    self::invalid($action, 'manager_id', 'Pilih akun Atasan yang tidak membentuk hubungan atasan melingkar.');
                }

                $visited[$parent] = true;
                $parent = $manager->manager_id;
            }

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

    private static function invalid(Action $action, string $field, string $message): never
    {
        throw ValidationException::withMessages(["mountedActions.{$action->getNestingIndex()}.data.$field" => $message]);
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::route('/')];
    }
}
