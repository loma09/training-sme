<?php

namespace App\Filament\Resources;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource\Pages\CreateTrainingBatch;
use App\Filament\Resources\TrainingBatchResource\Pages\EditTrainingBatch;
use App\Filament\Resources\TrainingBatchResource\Pages\ListTrainingBatches;
use App\Filament\Resources\TrainingBatchResource\Pages\SmeAttendance;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingMaterials;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingModules;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingQuestions;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingResults;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingTransition;
use App\Models\TrainingBatch;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
                        ->minDate(fn (string $operation) => $operation === 'create' ? today(TrainingBatch::POST_TEST_TIMEZONE) : null),
                    DatePicker::make('post_test_due_on')
                        ->label('Tenggat post-test Member')
                        ->afterOrEqual('scheduled_on')
                        ->helperText('Berlaku hingga akhir tanggal ini (WIB). Kosongkan jika tidak ada tenggat.'),
                    Select::make('training_category_id')->label('Kategori training')
                        ->relationship('trainingCategory', 'name')->exists('training_categories', 'id')->searchable(),
                    TextInput::make('pass_score')->label('Nilai minimal lulus')->integer()->required()->minValue(1)->maxValue(100)
                        ->default(fn (): int => config('training.pass_score'))
                        ->disabled(fn (?TrainingBatch $record): bool => $record?->assignments()->withTrashed()->whereHas('attempts')->exists() ?? false),
                    Toggle::make('requires_attendance')->label('Wajib hadir sosialisasi')
                        ->helperText('Peserta yang gagal perlu hadir lagi sebelum setiap tes ulang.')->default(true)
                        ->disabled(fn (?TrainingBatch $record): bool => $record && ($record->assignments()->withTrashed()->whereHas('attempts')->exists() || DB::table('briefings')->where('training_batch_id', $record->id)->exists())),
                    TextInput::make('trainer')->label('Trainer')->maxLength(150),
                    TextInput::make('location')->label('Lokasi')->maxLength(150),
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
                        ->helperText('Jika penugasan SME lama dialihkan seluruhnya ke satu penerus, akses pengelolaan kontennya ikut dialihkan.')
                        ->schema([
                            self::assignee('member_id', 'Peserta', TrainingRole::learnerRoles())
                                ->distinct()
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                            self::assignee('sme_id', 'SME pendamping', [TrainingRole::Sme]),
                        ]),
                ]),
        ]);
    }

    private static function assignee(string $name, string $label, array $roles): Select
    {
        return Select::make($name)
            ->label($label)
            ->searchable()
            ->required()
            ->options(fn (?TrainingBatch $record) => User::query()
                ->where(fn (Builder $query) => $query->whereNull('deactivated_at')
                    ->when($record, fn (Builder $query) => $query->orWhereIn('id', $record->assignments()->select($name))))
                ->whereIn('role', array_column($roles, 'value'))
                ->whereNotNull('email')->whereNotNull('password')
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'deactivated_at'])
                ->mapWithKeys(fn (User $user) => [$user->id => "$user->name ($user->email)".($user->deactivated_at ? ' · Nonaktif' : '')])
                ->all())
            ->rules([Rule::exists('users', 'id')->whereIn('role', array_column($roles, 'value'))->whereNotNull('email')->whereNotNull('password')])
            ->validationMessages([
                'exists' => 'Pilih akun dengan peran yang sesuai.',
                'in' => 'Pilih akun dengan peran yang sesuai.',
                'distinct' => 'Member ini sudah ditambahkan ke batch.',
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        return $user?->role === TrainingRole::Sme
            ? $query->whereHas('assignments', fn (Builder $assignments) => $assignments->where('sme_id', $user->id))
            : $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('scheduled_on', 'desc')
            ->columns([
                TextColumn::make('title')->label('Nama batch')->searchable()->sortable(),
                TextColumn::make('scheduled_on')->label('Tanggal training')->date('d M Y')->sortable(),
                TextColumn::make('trainingCategory.name')->label('Kategori')->placeholder('—'),
                TextColumn::make('assignments_count')->label('Peserta')->counts('assignments'),
                TextColumn::make('archived_at')->label('Diarsipkan')->dateTime('d M Y')->placeholder('—'),
            ])
            ->filters([
                TernaryFilter::make('archived')->label('Arsip')->placeholder('Semua batch')
                    ->trueLabel('Diarsipkan')->falseLabel('Aktif')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('archived_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('archived_at'),
                    ),
            ])
            ->emptyStateHeading('Belum ada batch training')
            ->recordActions([
                ActionGroup::make([
                    Action::make('briefings')->label('Sosialisasi peserta')->icon(Heroicon::OutlinedCalendarDays)
                        ->authorize('viewSmeAttendance')->visible(fn (TrainingBatch $record): bool => $record->requires_attendance && ! $record->archived_at)
                        ->url(fn (TrainingBatch $record): string => route('member.briefings', $record)),
                    Action::make('attendance')
                        ->label('Kehadiran SME')
                        ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                        ->authorize('viewSmeAttendance')
                        ->url(fn (TrainingBatch $record): string => static::getUrl('attendance', ['record' => $record])),
                    Action::make('materials')
                        ->label('Materi')
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->authorize('viewMaterials')
                        ->url(fn (TrainingBatch $record): string => static::getUrl('materials', ['record' => $record])),
                    Action::make('results')
                        ->label('Lihat hasil')
                        ->icon(Heroicon::OutlinedChartBar)
                        ->authorize('viewParticipantResults')
                        ->url(fn (TrainingBatch $record): string => static::getUrl('results', ['record' => $record])),
                    Action::make('transition')
                        ->label('Data transisi')
                        ->icon(Heroicon::OutlinedTableCells)
                        ->authorize('viewResults')
                        ->url(fn (TrainingBatch $record): string => static::getUrl('transition', ['record' => $record])),
                    EditAction::make()
                        ->label('Edit batch')
                        ->icon(Heroicon::OutlinedPencilSquare),
                    self::archiveAction('archive', 'Arsipkan batch', archive: true),
                    self::archiveAction('restore', 'Buka kembali batch', archive: false),
                    Action::make('deleteDraft')->label('Hapus batch')->color('danger')
                        ->authorize('delete')
                        ->requiresConfirmation()
                        ->modalDescription('Batch dan penugasan yang belum dipakai akan dihapus.')
                        ->successNotificationTitle('Batch dihapus')
                        ->action(function (TrainingBatch $record): void {
                            DB::transaction(function () use ($record): void {
                                $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($record->id);
                                Gate::authorize('delete', $batch);
                                foreach ($batch->smeSessions()->get() as $session) {
                                    $session->delete();
                                }
                                foreach ($batch->assignments()->get() as $assignment) {
                                    $assignment->forceDelete();
                                }
                                $batch->delete();
                            });
                        }),
                ])
                    ->label('Kelola')
                    ->icon(Heroicon::OutlinedChevronDown)
                    ->iconPosition('after')
                    ->button(),
            ]);
    }

    private static function archiveAction(string $name, string $label, bool $archive): Action
    {
        return Action::make($name)->label($label)->authorize('archive')
            ->visible(fn (TrainingBatch $record): bool => ($record->archived_at === null) === $archive)
            ->requiresConfirmation()
            ->modalDescription($archive
                ? 'Batch akan disembunyikan dari peserta. Riwayat tetap tersedia di panel pengelola.'
                : 'Batch akan ditampilkan kembali ke peserta sesuai penugasan dan tenggatnya.')
            ->successNotificationTitle($archive ? 'Batch diarsipkan' : 'Batch dibuka kembali')
            ->action(function (TrainingBatch $record) use ($archive): void {
                DB::transaction(function () use ($record, $archive): void {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($record->id);
                    Gate::authorize('archive', $batch);
                    if (($batch->archived_at === null) === $archive) {
                        $batch->archived_at = $archive ? now() : null;
                        $batch->save();
                    }
                });
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTrainingBatches::route('/'),
            'create' => CreateTrainingBatch::route('/create'),
            'edit' => EditTrainingBatch::route('/{record}/edit'),
            'results' => TrainingResults::route('/{record}/hasil'),
            'materials' => TrainingMaterials::route('/{record}/materi'),
            'modules' => TrainingModules::route('/{record}/modul'),
            'questions' => TrainingQuestions::route('/{record}/soal'),
            'attendance' => SmeAttendance::route('/{record}/kehadiran-sme'),
            'transition' => TrainingTransition::route('/{record}/data-transisi'),
        ];
    }
}
