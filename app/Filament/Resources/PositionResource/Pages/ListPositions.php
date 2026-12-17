<?php

namespace App\Filament\Resources\PositionResource\Pages;

use App\Filament\Resources\DepartmentResource;
use App\Filament\Resources\PositionResource;
use App\Models\Position;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\Url;

class ListPositions extends ListRecords
{
    protected static string $resource = PositionResource::class;

    #[Url(as: 'departemen')]
    public ?int $departmentId = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('departments')->label('Departemen & Jabatan')->outlined()
                ->url(fn (): string => DepartmentResource::getUrl()),
            CreateAction::make()->label('Tambah jabatan')
                ->fillForm(fn (): array => ['department_id' => $this->departmentId])
                ->using(fn (array $data, Action $action): Position => PositionResource::savePosition($data, $action)),
        ];
    }
}
