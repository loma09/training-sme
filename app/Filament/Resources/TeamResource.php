<?php

namespace App\Filament\Resources;

use App\Enums\TrainingRole;
use App\Filament\Resources\TeamResource\Pages\ListTeams;
use App\Models\Team;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

class TeamResource extends Resource
{
    protected static ?string $model = Team::class;

    protected static ?string $slug = 'tim';

    protected static ?string $modelLabel = 'Tim';

    protected static ?string $pluralModelLabel = 'Tim';

    protected static string|\UnitEnum|null $navigationGroup = 'Master data';

    protected static ?int $navigationSort = 12;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('department_id')->label('Departemen')->relationship('department', 'name')->searchable()->required()->live()
                ->afterStateUpdated(fn (Set $set) => $set('add_members', [])),
            TextInput::make('name')->label('Nama tim')->trim()->maxLength(150)->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('department_id', $get('department_id'))),
            self::memberPicker(fn (Get $get) => $get('department_id'))
                ->label('Anggota tim')->visibleOn('create')
                ->disabled(fn (Get $get) => blank($get('department_id'))),
        ]);
    }

    private static function eligibleAccounts(): Builder
    {
        return User::query()->whereIn('role', TrainingRole::learnerRoles())
            ->whereNull('deactivated_at')->whereNotNull('password')->whereNotNull('email')
            ->where('email', '!=', '')->where('password', '!=', '');
    }

    private static function memberLabel(User $user): string
    {
        return $user->name.' · '.$user->role->label().' · '.($user->employee_number ?: $user->email);
    }

    public static function memberPicker(\Closure $department): Select
    {
        return Select::make('add_members')->label('Tambah anggota')
            ->multiple()->searchable()->placeholder('Cari nama anggota')->noSearchResultsMessage('Nama tidak ditemukan di daftar anggota yang tersedia.')
            ->noOptionsMessage('Belum ada akun yang tersedia. Periksa departemen dan tim di menu Karyawan.')
            ->helperText('Pilih akun Member, HR, atau SME yang aktif di departemen ini. Untuk memindahkan anggota, keluarkan dulu dari tim lama.')
            ->options(function (Get $get, ?Model $record) use ($department): array {
                $id = $department($get, $record);
                if (blank($id)) {
                    return [];
                }

                return self::eligibleAccounts()->where('department_id', $id)->whereNull('team_id')
                    ->orderBy('name')->get(['id', 'name', 'employee_number', 'email', 'role'])
                    ->mapWithKeys(fn (User $user) => [$user->id => self::memberLabel($user)])->all();
            })
            ->validationMessages(['in' => 'Periksa kembali anggota. Pilih akun aktif yang tersedia di departemen tim.']);
    }

    public static function createTeam(array $data, Action $action): Team
    {
        Gate::authorize('create', Team::class);

        return DB::transaction(function () use ($data, $action): Team {
            $team = Team::create(['department_id' => $data['department_id'], 'name' => $data['name']]);
            self::saveMembers($team, ['add_members' => $data['add_members'] ?? []], $action);

            return $team;
        }, attempts: 3);
    }

    public static function saveMembers(Team $team, array $data, Action $action): void
    {
        $add = $data['add_members'] ?? [];
        $remove = $data['remove_members'] ?? [];
        $ids = [...$add, ...$remove];
        if (empty($ids)) {
            return;
        }

        $users = self::eligibleAccounts()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $locked = Team::query()->lockForUpdate()->findOrFail($team->id);
        foreach (['add_members' => $add, 'remove_members' => $remove] as $field => $selected) {
            $adding = $field === 'add_members';
            foreach ($selected as $id) {
                $user = $users->get($id);
                if (! $user || $user->department_id !== $locked->department_id || $user->team_id !== ($adding ? null : $locked->id)) {
                    throw ValidationException::withMessages([
                        "mountedActions.{$action->getNestingIndex()}.data.$field" => 'Keanggotaan atau status akun berubah. Buka kembali daftar dan pilih ulang anggota.',
                    ]);
                }
                $user->team_id = $adding ? $locked->id : null;
                $user->save();
            }
        }
    }

    private static function membersAction(): Action
    {
        return Action::make('members')->label('Anggota')->authorize('update')
            ->modalHeading(fn (Team $record) => 'Anggota tim '.$record->name)
            ->modalDescription(fn (Team $record) => 'Departemen '.$record->department->name)
            ->modalSubmitActionLabel('Simpan anggota')->modalCancelActionLabel('Batal')
            ->schema([
                self::memberPicker(fn (Get $get, Team $record) => $record->department_id),
                CheckboxList::make('remove_members')->label('Keluarkan dari tim')
                    ->helperText('Centang hanya anggota yang ingin dikeluarkan. Riwayat training tetap tersimpan.')
                    ->options(fn (Team $record) => self::eligibleAccounts()->where('team_id', $record->id)
                        ->orderBy('name')->get(['id', 'name', 'employee_number', 'email', 'role'])
                        ->mapWithKeys(fn (User $user) => [$user->id => self::memberLabel($user)]))
                    ->visible(fn (Team $record) => self::eligibleAccounts()->where('team_id', $record->id)->exists()),
            ])
            ->action(fn (Team $record, array $data, Action $action) => DB::transaction(
                fn () => self::saveMembers($record, $data, $action), attempts: 3))
            ->successNotificationTitle('Keanggotaan tim disimpan');
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->label('Nama tim')->searchable()->sortable(),
                TextColumn::make('department.name')->label('Departemen')->searchable()->sortable(),
                TextColumn::make('employees.name')->label('Nama anggota')->searchable()->wrap()
                    ->listWithLineBreaks()->limitList(3)->expandableLimitedList()->placeholder('Belum ada anggota'),
                TextColumn::make('employees_count')->label('Aktif')
                    ->counts(['employees' => fn ($query) => $query->whereNull('deactivated_at')]),
            ])
            ->recordActions([self::membersAction(), EditAction::make()
                ->using(fn (Team $record, array $data, Action $action): Team => DB::transaction(function () use ($record, $data, $action): Team {
                    $team = Team::query()->lockForUpdate()->findOrFail($record->id);

                    if ((int) $data['department_id'] !== (int) $team->department_id
                        && User::query()->where('team_id', $team->id)->exists()) {
                        throw ValidationException::withMessages([
                            "mountedActions.{$action->getNestingIndex()}.data.department_id" => 'Tim masih memiliki anggota. Pindahkan anggota melalui menu Karyawan sebelum mengubah departemen tim.',
                        ]);
                    }

                    $team->update($data);

                    return $team;
                })), DeleteAction::make()->label('Hapus')->authorize('delete')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListTeams::route('/')];
    }
}
