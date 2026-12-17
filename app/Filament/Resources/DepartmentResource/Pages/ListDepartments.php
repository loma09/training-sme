<?php

namespace App\Filament\Resources\DepartmentResource\Pages;

use App\Filament\Resources\DepartmentResource;
use App\Filament\Resources\PositionResource;
use App\Filament\Widgets\PositionHierarchy;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDepartments extends ListRecords
{
    protected static string $resource = DepartmentResource::class;

    public function getSubheading(): ?string
    {
        return 'Kelola departemen dan tentukan jabatan yang menjadi atasan.';
    }

    protected function getHeaderWidgets(): array
    {
        return [PositionHierarchy::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('positions')->label('Kelola jabatan')->outlined()->url(fn (): string => PositionResource::getUrl()),
            CreateAction::make()->label('Tambah departemen'),
        ];
    }
}
