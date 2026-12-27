<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TrainingCategoryResource\Pages\ListTrainingCategories;
use App\Models\TrainingBatch;
use App\Models\TrainingCategory;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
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
        return $schema->components(self::categoryFields(true));
    }

    public static function categoryFields(bool $ignoreRecord = false): array
    {
        return [
            TextInput::make('name')->label('Nama kategori')->trim()->maxLength(150)->required()
                ->unique(table: TrainingCategory::class, ignoreRecord: $ignoreRecord),
        ];
    }

    private static function batchesAction(): Action
    {
        return Action::make('batches')->label('Kelola batch')
            ->visible(fn () => Gate::allows('create', TrainingBatch::class))
            ->authorize(fn (TrainingCategory $record) => Gate::allows('update', $record) && Gate::allows('create', TrainingBatch::class))
            ->modalHeading(fn (TrainingCategory $record) => 'Batch · '.$record->name)
            ->modalDescription('Pilih batch aktif yang belum memiliki kategori. Untuk mengganti kategori yang sudah terisi, buka Edit batch.')
            ->modalSubmitActionLabel('Simpan kategori')->modalCancelActionLabel('Batal')
            ->schema([
                Select::make('add')->label('Tambahkan ke kategori')->multiple()->searchable()
                    ->placeholder('Cari batch tanpa kategori')
                    ->options(fn () => self::batchOptions(null)),
                Select::make('remove')->label('Lepaskan dari kategori')->multiple()->searchable()
                    ->placeholder('Pilih batch yang ingin dikeluarkan')
                    ->options(fn (TrainingCategory $record) => self::batchOptions($record->id)),
            ])
            ->action(function (TrainingCategory $record, array $data, Action $action): void {
                DB::transaction(function () use ($record, $data, $action): void {
                    $category = TrainingCategory::query()->lockForUpdate()->findOrFail($record->id);
                    Gate::authorize('update', $category);
                    foreach (['add', 'remove'] as $field) {
                        $ids = $data[$field] ?? [];
                        $adding = $field === 'add';
                        $batches = TrainingBatch::whereKey($ids)->whereNull('archived_at')
                            ->where('training_category_id', $adding ? null : $category->id)
                            ->orderBy('id')->lockForUpdate()->get();
                        if ($batches->count() !== count($ids)) {
                            throw ValidationException::withMessages([
                                "mountedActions.{$action->getNestingIndex()}.data.$field" => 'Batch berubah. Buka kembali daftar dan pilih ulang.',
                            ]);
                        }
                        foreach ($batches as $batch) {
                            Gate::authorize('update', $batch);
                            $batch->update(['training_category_id' => $adding ? $category->id : null]);
                        }
                    }
                }, attempts: 3);
            })
            ->successNotificationTitle('Kategori batch disimpan');
    }

    private static function batchOptions(?int $category): array
    {
        return TrainingBatch::whereNull('archived_at')->where('training_category_id', $category)
            ->orderByDesc('scheduled_on')->get(['id', 'title', 'scheduled_on'])
            ->mapWithKeys(fn (TrainingBatch $batch) => [$batch->id => $batch->title.' · '.$batch->scheduled_on->format('d/m/Y').' · #'.$batch->id])->all();
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->recordTitleAttribute('name')
            ->columns([TextColumn::make('name')->label('Nama kategori')->searchable()->sortable(),
                TextColumn::make('batches.title')->label('Nama batch')->searchable()->wrap()
                    ->listWithLineBreaks()->limitList(3)->expandableLimitedList()->placeholder('Belum ada batch'),
                TextColumn::make('batches_count')->label('Batch training')->counts('batches')->sortable(),
            ])
            ->recordActions([self::batchesAction(), EditAction::make(), DeleteAction::make()->label('Hapus')->authorize('delete')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListTrainingCategories::route('/')];
    }
}
