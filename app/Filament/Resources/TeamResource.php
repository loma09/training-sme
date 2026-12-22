<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TeamResource\Pages\ListTeams;
use App\Models\Team;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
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
            Select::make('department_id')->label('Departemen')->relationship('department', 'name')->searchable()->required(),
            TextInput::make('name')->label('Nama tim')->trim()->maxLength(150)->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('department_id', $get('department_id'))),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->label('Nama tim')->searchable()->sortable(),
                TextColumn::make('department.name')->label('Departemen')->searchable()->sortable(),
            ])
            ->recordActions([EditAction::make()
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
