<?php

namespace App\Filament\Resources;

use App\Filament\Actions\ManageEmployees;
use App\Filament\Resources\DepartmentResource\Pages\ListDepartments;
use App\Models\Department;
use App\Models\Team;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Unique;

class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static ?string $slug = 'departemen';

    protected static ?string $modelLabel = 'Departemen';

    protected static ?string $pluralModelLabel = 'Departemen & Jabatan';

    protected static string|\UnitEnum|null $navigationGroup = 'Master data';

    protected static ?int $navigationSort = 11;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama departemen')->trim()->maxLength(150)->required()->unique(ignoreRecord: true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->recordTitleAttribute('name')
            ->modifyQueryUsing(fn ($query) => $query->with([
                'positions' => fn ($positions) => $positions
                    ->with('reportsTo.department')->withCount('employees')->withExists('subordinatePositions')->orderBy('id'),
            ]))
            ->columns([
                ViewColumn::make('name')->label('Nama departemen')->searchable()->sortable()
                    ->disabledClick()->view('filament.departments.hierarchy-column'),
                TextColumn::make('employees_count')->label('Karyawan')->counts('employees')->sortable(),
                TextColumn::make('positions_count')->label('Jabatan')->counts('positions')->sortable(),
                TextColumn::make('teams.name')->label('Nama tim')->listWithLineBreaks()->limitList(3)->expandableLimitedList()
                    ->placeholder('Belum ada tim')->searchable(),
                TextColumn::make('teams_count')->label('Tim')->counts('teams')->sortable(),
            ])
            ->recordActions([
                ManageEmployees::make(),
                Action::make('addTeam')->label('Tambah tim')
                    ->authorize(fn () => Gate::allows('create', Team::class))
                    ->modalHeading(fn (Department $record) => 'Tambah tim di '.$record->name)
                    ->modalSubmitActionLabel('Simpan tim')
                    ->schema([
                        TextInput::make('name')->label('Nama tim')->required()->trim()->maxLength(150)
                            ->unique(table: Team::class, ignoreRecord: false, modifyRuleUsing: fn (Unique $rule, Department $record) => $rule->where('department_id', $record->id)),
                        TeamResource::memberPicker(fn ($get, Department $record) => $record->id),
                    ])
                    ->action(fn (array $data, Action $action, Department $record) => TeamResource::createTeam([...$data, 'department_id' => $record->id], $action)),
                Action::make('addPosition')->label('Tambah jabatan')
                    ->url(fn (Department $record): string => PositionResource::getUrl(parameters: ['departemen' => $record->id, 'action' => 'create'])),
                EditAction::make()->label('Ganti nama'),
                DeleteAction::make()->label('Hapus departemen')->authorize('delete'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListDepartments::route('/')];
    }
}
