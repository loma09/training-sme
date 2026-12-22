<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TrainingCategoryResource\Pages\ListTrainingCategories;
use App\Models\TrainingCategory;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class TrainingCategoryResource extends Resource
{
    protected static ?string $model = TrainingCategory::class;

    protected static ?string $slug = 'kategori-training';

    protected static ?string $modelLabel = 'Kategori training';

    protected static ?string $pluralModelLabel = 'Kategori training';

    protected static string|UnitEnum|null $navigationGroup = 'Master data';

    protected static ?int $navigationSort = 13;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama kategori')->trim()->maxLength(150)->required()->unique(ignoreRecord: true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->recordTitleAttribute('name')
            ->columns([TextColumn::make('name')->label('Nama kategori')->searchable()->sortable()])
            ->recordActions([EditAction::make(), DeleteAction::make()->label('Hapus')->authorize('delete')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListTrainingCategories::route('/')];
    }
}
