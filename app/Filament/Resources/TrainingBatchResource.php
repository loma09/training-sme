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
use App\Filament\Resources\TrainingBatchResource\Pages\ViewTrainingBatch;
use App\Models\Department;
use App\Models\Position;
use App\Models\Team;
use App\Models\TrainingAssignment;
use App\Models\TrainingBatch;
use App\Models\TrainingCategory;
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
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TrainingBatchResource extends Resource
{
    protected static ?string $model = TrainingBatch::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $slug = 'batch-training';

    protected static ?string $modelLabel = 'batch training';

    protected static ?string $pluralModelLabel = 'Batch training';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi batch')->columns(2)->columnSpanFull()->schema(self::informationFields()),
            Section::make('Jadwal dan aturan')->columns(2)->columnSpanFull()->schema(self::scheduleFields()),
            Section::make('Penugasan peserta')->columnSpanFull()->schema(self::assignmentFields()),
        ]);
    }

    public static function informationFields(): array
    {
        return [
            TextInput::make('title')->label('Nama batch')->required()->maxLength(150),
            Select::make('training_category_id')->label('Kategori training')->placeholder('Pilih kategori')->helperText('Kelompokkan batch berdasarkan topik, misalnya K3. Kategori bisa difilter di laporan kepatuhan.')
                ->relationship('trainingCategory', 'name')->exists('training_categories', 'id')->searchable()->preload()
                ->createOptionForm(TrainingCategoryResource::categoryFields())
                ->createOptionUsing(function (array $data): int {
                    Gate::authorize('create', TrainingCategory::class);

                    return TrainingCategory::create(['name' => $data['name']])->id;
                }),
            TextInput::make('trainer')->label('Trainer')->maxLength(150),
            TextInput::make('location')->label('Lokasi')->maxLength(150),
            Textarea::make('description')
                ->label('Catatan')
                ->rows(3)
                ->maxLength(2000)
                ->columnSpanFull(),
        ];
    }

    public static function scheduleFields(): array
    {
        return [
            DatePicker::make('scheduled_on')
                ->label('Tanggal training')
                ->required()
                ->minDate(fn (string $operation) => $operation === 'create' ? today(TrainingBatch::POST_TEST_TIMEZONE) : null),
            DatePicker::make('post_test_due_on')
                ->label('Tenggat post-test Member')
                ->afterOrEqual('scheduled_on')
                ->helperText('Berlaku hingga akhir tanggal ini (WIB). Kosongkan jika tidak ada tenggat.'),
            TextInput::make('pass_score')->label('Nilai minimal lulus')->integer()->required()->minValue(1)->maxValue(100)
                ->default(fn (): int => config('training.pass_score'))
                ->disabled(fn (?TrainingBatch $record): bool => $record?->assignments()->withTrashed()->whereHas('attempts')->exists() ?? false),
            Toggle::make('requires_attendance')->label('Wajib hadir sosialisasi')
                ->helperText('Peserta yang gagal perlu hadir lagi sebelum setiap tes ulang.')->default(true)
                ->disabled(fn (?TrainingBatch $record): bool => $record && ($record->assignments()->withTrashed()->whereHas('attempts')->exists() || DB::table('briefings')->where('training_batch_id', $record->id)->exists())),
        ];
    }

    public static function assignmentFields(): array
    {
        return [
            Repeater::make('assignments')
                ->label('Daftar peserta')
                ->hintActions([
                    self::groupAction('addTeam', 'Tim', 'team_id', Team::class),
                    self::groupAction('addDepartment', 'Departemen', 'department_id', Department::class),
                    self::groupAction('addPosition', 'Jabatan', 'position_id', Position::class),
                ])
                ->addActionLabel('Tambah peserta')
                ->defaultItems(1)
                ->required()->minItems(1)
                ->reorderable(false)
                ->columns(2)
                ->helperText(fn (string $operation) => $operation === 'create'
                    ? 'Pilih satu SME untuk setiap peserta. Satu SME dapat mendampingi beberapa peserta.'
                    : 'Jika penugasan SME lama dialihkan seluruhnya ke satu penerus, akses pengelolaan kontennya ikut dialihkan.')
                ->schema([
                    self::assignee('member_id', 'Peserta', TrainingRole::learnerRoles())
                        ->distinct()
                        ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                    self::assignee('sme_id', 'SME pendamping', [TrainingRole::Sme]),
                ]),
        ];
    }

    private static function groupAction(string $name, string $label, string $column, string $model): Action
    {
        return Action::make($name)
            ->label('Dari '.strtolower($label))->icon(Heroicon::OutlinedUserGroup)
            ->modalHeading('Tambah peserta dari '.strtolower($label))
            ->modalDescription('Anggota aktif dengan akun peserta akan masuk ke daftar. Peserta yang sudah dipilih dan SME pendamping dilewati. Periksa daftar sebelum menyimpan batch.')
            ->modalSubmitActionLabel('Tambahkan ke daftar')->modalCancelActionLabel('Batal')
            ->schema([
                Select::make($column)->label($label)->required()->searchable()
                    ->options(fn () => $model === Department::class
                        ? Department::orderBy('name')->pluck('name', 'id')
                        : $model::with('department')->orderBy('name')->get()
                            ->mapWithKeys(fn ($unit) => [$unit->id => $unit->department->name.' · '.$unit->name])),
                Select::make('sme_id')->label('SME untuk peserta baru')->required()->searchable()
                    ->options(fn () => User::query()->where('role', TrainingRole::Sme)->whereNull('deactivated_at')
                        ->whereNotNull('email')->whereNotNull('password')->orderBy('name')
                        ->get(['id', 'name', 'email'])->mapWithKeys(fn (User $sme) => [$sme->id => "$sme->name ($sme->email)"])),
            ])
            ->action(function (Repeater $component, array $data, Action $action) use ($column): void {
                $items = $component->getRawState() ?? [];
                $members = array_filter(array_column($items, 'member_id'));
                if (in_array($data['sme_id'], $members)) {
                    Notification::make()->warning()->title('SME ini sudah menjadi peserta. Pilih SME lain.')->send();
                    $action->halt();
                }
                $exclude = [...$members, ...array_filter(array_column($items, 'sme_id')), $data['sme_id']];
                $newMembers = User::query()->where($column, $data[$column])
                    ->whereIn('role', array_column(TrainingRole::learnerRoles(), 'value'))
                    ->whereNull('deactivated_at')->whereNotNull('email')->whereNotNull('password')
                    ->whereNotIn('id', $exclude)->orderBy('name')->pluck('id');
                if ($newMembers->isEmpty()) {
                    Notification::make()->warning()->title('Semua peserta yang memenuhi syarat sudah dipilih atau kelompok ini belum memiliki akun aktif.')->send();
                    $action->halt();
                }
                $items = array_filter($items, fn ($row) => filled($row['member_id'] ?? null) || filled($row['sme_id'] ?? null));
                foreach ($newMembers as $id) {
                    $items[$component->generateUuid() ?? count($items)] = ['member_id' => $id, 'sme_id' => $data['sme_id']];
                }
                $component->rawState($items);
                $component->callAfterStateUpdated();
                Notification::make()->success()->title($newMembers->count().' peserta ditambahkan ke daftar')->send();
            });
    }

    private static function assignee(string $name, string $label, array $roles): Select
    {
        return Select::make($name)
            ->label($label)
            ->placeholder($name === 'member_id' ? 'Pilih peserta' : 'Pilih SME')
            ->searchable()
            ->required()
            ->options(fn (?TrainingBatch $record) => self::assigneeOptions($name, $roles, $record))
            ->rules([Rule::exists('users', 'id')->whereIn('role', array_column($roles, 'value'))->whereNotNull('email')->whereNotNull('password')])
            ->validationMessages([
                'exists' => 'Pilih akun dengan peran yang sesuai.',
                'in' => 'Pilih akun dengan peran yang sesuai.',
                'distinct' => 'Member ini sudah ditambahkan ke batch.',
            ]);
    }

    private static function assigneeOptions(string $name, array $roles, ?TrainingBatch $record): array
    {
        $key = 'training.assignee.'.$name.'.'.($record?->id ?? 'new');

        return request()->attributes->get($key) ?? tap(User::query()
            ->where(fn (Builder $query) => $query->whereNull('deactivated_at')
                ->when($record, fn (Builder $query) => $query->orWhereIn('id', $record->assignments()->select($name))))
            ->whereIn('role', array_column($roles, 'value'))
            ->whereNotNull('email')->whereNotNull('password')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'deactivated_at'])
            ->mapWithKeys(fn (User $user) => [$user->id => "$user->name ($user->email)".($user->deactivated_at ? ' · Nonaktif' : '')])
            ->all(), fn ($options) => request()->attributes->set($key, $options));
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        return $user?->role === TrainingRole::Sme
            ? $query->whereHas('assignments', fn (Builder $assignments) => $assignments->where('sme_id', $user->id))
            : $query;
    }

    private static function teamParticipants(): Builder
    {
        return User::query()->whereNotNull('team_id')
            ->whereIn('id', TrainingAssignment::query()
                ->whereIn('training_batch_id', static::getEloquentQuery()->select('id'))
                ->when(auth()->user()->role === TrainingRole::Sme, fn ($q) => $q->where('sme_id', auth()->id()))
                ->select('member_id'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (TrainingBatch $record): string => static::getUrl('view', ['record' => $record]))
            ->defaultSort('scheduled_on', 'desc')
            ->columns([
                TextColumn::make('title')->label('Nama batch')->searchable()->sortable(),
                TextColumn::make('scheduled_on')->label('Tanggal training')->date('d M Y')->sortable(),
                TextColumn::make('trainingCategory.name')->label('Kategori')->placeholder('—'),
                TextColumn::make('assignments_count')->label('Peserta')->counts('assignments'),
                TextColumn::make('archived_at')->label('Diarsipkan')->dateTime('d M Y')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('training_category_id')->label('Kategori training')->options(fn () => TrainingCategory::whereIn('id', static::getEloquentQuery()->select('training_category_id'))->orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('team')->label('Tim peserta saat ini')->searchable()
                    ->options(fn () => Team::with('department')->whereIn('id', self::teamParticipants()->select('team_id'))
                        ->orderBy('name')->get()->mapWithKeys(fn (Team $team) => [$team->id => $team->department->name.' · '.$team->name]))
                    ->query(fn (Builder $query, array $data) => $query->when(filled($data['value'] ?? null), fn (Builder $q) => $q->whereHas('assignments', fn (Builder $a) => $a
                        ->when(auth()->user()->role === TrainingRole::Sme, fn ($a) => $a->where('sme_id', auth()->id()))
                        ->whereHas('member', fn ($u) => $u->where('team_id', $data['value']))))),
                TernaryFilter::make('archived')->label('Arsip')->placeholder('Semua batch')
                    ->trueLabel('Diarsipkan')->falseLabel('Aktif')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('archived_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('archived_at'),
                    ),
            ])
            ->emptyStateHeading('Belum ada batch training')
            ->recordActions([
                Action::make('detail')->label('Detail')->url(fn (TrainingBatch $record): string => static::getUrl('view', ['record' => $record])),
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
                ? 'Batch disembunyikan dari peserta. Sesi sosialisasi yang belum berakhir dan belum memiliki catatan kehadiran akan dibatalkan. Evaluasi dan pengingat tetap berjalan.'
                : 'Batch akan ditampilkan kembali ke peserta sesuai penugasan dan tenggatnya.')
            ->successNotificationTitle($archive ? 'Batch diarsipkan' : 'Batch dibuka kembali')
            ->action(function (TrainingBatch $record) use ($archive): void {
                DB::transaction(function () use ($record, $archive): void {
                    $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($record->id);
                    Gate::authorize('archive', $batch);
                    if (($batch->archived_at === null) === $archive) {
                        if ($archive) {
                            $batch->cancelUpcomingBriefings();
                        }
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
            'view' => ViewTrainingBatch::route('/{record}/detail'),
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
