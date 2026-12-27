<?php

namespace App\Filament\Resources\DepartmentResource\Pages;

use App\Filament\Actions\ManageEmployees;
use App\Filament\Resources\DepartmentResource;
use App\Filament\Resources\PositionResource;
use App\Models\Position;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ListDepartments extends ListRecords
{
    protected static string $resource = DepartmentResource::class;

    public function getSubheading(): ?string
    {
        return 'Klik nama departemen untuk melihat hierarki. Aksi hapus tersedia untuk departemen dan jabatan yang belum digunakan.';
    }

    public function positionEmployeesAction(): Action
    {
        return ManageEmployees::make('positionEmployees')
            ->model(Position::class)
            ->record(fn (array $arguments): ?Position => Position::query()
                ->where('department_id', $arguments['department'] ?? null)
                ->find($arguments['position'] ?? null))
            ->hidden(fn (?Position $record): bool => $record === null)
            ->authorize(fn (?Position $record): bool => $record && Gate::allows('update', $record));
    }

    public function deletePositionAction(): DeleteAction
    {
        return DeleteAction::make('deletePosition')
            ->model(Position::class)
            ->record(fn (array $arguments): ?Position => Position::query()
                ->where('department_id', $arguments['department'] ?? null)
                ->find($arguments['position'] ?? null))
            ->recordTitleAttribute('name')
            ->hidden(fn (?Position $record): bool => $record === null)
            ->authorize(fn (?Position $record): bool => $record !== null && Gate::allows('delete', $record))
            ->using(fn (Position $record): bool => DB::transaction(function () use ($record): bool {
                $position = Position::query()->where('department_id', $record->department_id)->lockForUpdate()->findOrFail($record->id);
                Gate::authorize('delete', $position);

                return (bool) $position->delete();
            }));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('positions')->label('Kelola jabatan')->outlined()->url(fn (): string => PositionResource::getUrl()),
            CreateAction::make()->label('Tambah departemen'),
        ];
    }
}
