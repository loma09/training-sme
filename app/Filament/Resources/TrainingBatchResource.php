<?php

namespace App\Filament\Resources;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource\Pages\CreateTrainingBatch;
use App\Filament\Resources\TrainingBatchResource\Pages\EditTrainingBatch;
use App\Filament\Resources\TrainingBatchResource\Pages\ListTrainingBatches;
use App\Models\TrainingBatch;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;

class TrainingBatchResource extends Resource
{
    protected static ?string $model = TrainingBatch::class;

    protected static ?string $slug = 'batch-training';

    protected static ?string $modelLabel = 'batch training';

    protected static ?string $pluralModelLabel = 'Batch training';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Detail batch')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('title')->label('Nama batch')->required()->maxLength(150),
                    DatePicker::make('scheduled_on')
                        ->label('Tanggal training')
                        ->required()
                        ->minDate(fn (string $operation) => $operation === 'create' ? today() : null),
                    Textarea::make('description')
                        ->label('Catatan')
                        ->rows(3)
                        ->maxLength(2000)
                        ->columnSpanFull(),
                ]),
            Section::make('Penugasan peserta')
                ->columnSpanFull()
                ->schema([
                    Repeater::make('assignments')
                        ->hiddenLabel()
                        ->addActionLabel('Tambah peserta')
                        ->defaultItems(1)
                        ->minItems(1)
                        ->reorderable(false)
                        ->columns(2)
                        ->schema([
                            self::assignee('member_id', 'Member', TrainingRole::Member)
                                ->distinct()
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                            self::assignee('sme_id', 'SME pendamping', TrainingRole::Sme),
                        ]),
                ]),
        ]);
    }

    private static function assignee(string $name, string $label, TrainingRole $role): Select
    {
        return Select::make($name)
            ->label($label)
            ->searchable()
            ->required()
            ->options(fn () => User::query()
                ->where('role', $role->value)
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->mapWithKeys(fn (User $user) => [$user->id => "$user->name ($user->email)"])
                ->all())
            ->rules([Rule::exists('users', 'id')->where('role', $role->value)])
            ->validationMessages([
                'exists' => 'Pilih akun dengan peran yang sesuai.',
                'in' => 'Pilih akun dengan peran yang sesuai.',
                'distinct' => 'Member ini sudah ditambahkan ke batch.',
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('scheduled_on', 'desc')
            ->columns([
                TextColumn::make('title')->label('Nama batch')->searchable()->sortable(),
                TextColumn::make('scheduled_on')->label('Tanggal training')->date('d M Y')->sortable(),
                TextColumn::make('assignments_count')->label('Peserta')->counts('assignments'),
            ])
            ->emptyStateHeading('Belum ada batch training')
            ->recordActions([EditAction::make()->label('Edit batch')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTrainingBatches::route('/'),
            'create' => CreateTrainingBatch::route('/create'),
            'edit' => EditTrainingBatch::route('/{record}/edit'),
        ];
    }
}
