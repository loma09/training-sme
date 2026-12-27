<?php

namespace App\Filament\Resources;

use App\Filament\Actions\ManageEmployees;
use App\Filament\Resources\PositionResource\Pages\ListPositions;
use App\Models\Position;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

class PositionResource extends Resource
{
    protected static ?string $model = Position::class;

    protected static ?string $slug = 'jabatan';

    protected static ?string $modelLabel = 'Jabatan';

    protected static ?string $pluralModelLabel = 'Jabatan';

    protected static bool $shouldRegisterNavigation = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('department_id')->label('Departemen')
                ->relationship('department', 'name')->searchable()->required()->live()
                ->disabledOn('edit')->dehydrated()
                ->exists('departments', 'id'),
            TextInput::make('name')->label('Nama jabatan')->trim()->required()->maxLength(150)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('department_id', $get('department_id'))),
            Select::make('reports_to_id')->label('Jabatan atasan')->searchable()
                ->options(fn (?Position $record): array => Position::query()
                    ->with('department')->orderBy('name')
                    ->when($record, fn ($query) => $query->whereKeyNot($record->id))->get()
                    ->mapWithKeys(fn (Position $position): array => [$position->id => $position->name.' · '.$position->department->name])->all())
                ->placeholder('Tanpa jabatan atasan')
                ->helperText('Jabatan atasan bisa berasal dari departemen lain.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->recordTitleAttribute('name')->defaultSort('name')
            ->defaultGroup(Group::make('department.name')->label('Departemen')->collapsible())
            ->columns([
                TextColumn::make('name')->label('Jabatan')->searchable()->sortable(),
                TextColumn::make('reportsTo.name')->label('Jabatan atasan')
                    ->description(fn (Position $record): ?string => $record->reportsTo?->department->name)
                    ->placeholder('Tanpa atasan'),
                TextColumn::make('employees.name')->label('Nama karyawan')->searchable()
                    ->listWithLineBreaks()->limitList(3)->expandableLimitedList()->placeholder('Belum terisi'),
                TextColumn::make('employees_count')->label('Karyawan')->counts('employees'),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with(['department', 'reportsTo.department']))
            ->recordActions([
                ManageEmployees::make(),
                EditAction::make()->label('Ubah')
                    ->using(fn (Position $record, array $data, Action $action): Position => self::savePosition($data, $action, $record)),
                DeleteAction::make()->label('Hapus')->authorize('delete'),
            ]);
    }

    public static function savePosition(array $data, Action $action, ?Position $record = null): Position
    {
        return DB::transaction(function () use ($data, $action, $record): Position {
            $positions = Position::query()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $position = $record ? ($positions->get($record->id) ?? abort(404)) : new Position;

            if ($position->exists) {
                Gate::authorize('update', $position);
                $data['department_id'] = $position->department_id;
            } else {
                Gate::authorize('create', Position::class);
            }

            $seen = $position->exists ? [$position->id => true] : [];
            $parentId = $data['reports_to_id'] ?? null;
            while ($parentId !== null) {
                $parent = $positions->get($parentId);
                if ($parent === null || isset($seen[$parentId])) {
                    throw ValidationException::withMessages([
                        "mountedActions.{$action->getNestingIndex()}.data.reports_to_id" => 'Pilih jabatan atasan yang tidak membentuk siklus.',
                    ]);
                }

                $seen[$parentId] = true;
                $parentId = $parent->reports_to_id;
            }

            $position->fill($data)->save();

            return $position;
        }, attempts: 3);
    }

    public static function getPages(): array
    {
        return ['index' => ListPositions::route('/')];
    }
}
