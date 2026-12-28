<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TrainingAuditEntryResource\Pages\ListTrainingAuditEntries;
use App\Models\TrainingAuditEntry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TrainingAuditEntryResource extends Resource
{
    protected static ?string $model = TrainingAuditEntry::class;

    protected static ?string $slug = 'audit-training';

    protected static ?string $modelLabel = 'Audit training';

    protected static ?string $pluralModelLabel = 'Audit training';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 80;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y, H:i')->timezone('Asia/Jakarta')->sortable(),
            TextColumn::make('actor.name')->label('Pelaku')->placeholder('Sistem')->searchable(),
            TextColumn::make('ip_address')->label('Alamat IP')->placeholder('—'),
            TextColumn::make('subject_type')->label('Data')->formatStateUsing(fn (string $state): string => match ($state) {
                'Auth' => 'Autentikasi',
                'User' => 'Karyawan',
                'Department' => 'Departemen',
                'Position' => 'Jabatan',
                'Team' => 'Tim',
                'TrainingCategory' => 'Kategori training',
                'TrainingBatch' => 'Batch training',
                'TrainingAssignment' => 'Penugasan',
                'SmeTrainingSession' => 'Kehadiran SME',
                'TrainingMaterial' => 'Materi',
                'TrainingQuestion' => 'Soal',
                'TrainingAttempt' => 'Hasil post-test',
                'TrainingTransitionRecord' => 'Data transisi',
                'TrainingModule' => 'Modul training',
                'Briefing' => 'Sesi sosialisasi',
                'BriefingMember' => 'Kehadiran sosialisasi',
                'BehaviorReview' => 'Evaluasi perilaku',
                default => $state,
            }),
            TextColumn::make('subject_id')->label('ID data')->placeholder('—')->sortable(),
            TextColumn::make('operation')->label('Perubahan')->formatStateUsing(fn (string $state): string => match ($state) {
                'created' => 'Dibuat',
                'updated' => 'Diubah',
                'removed' => 'Dihapus dari penugasan',
                'password_changed' => 'Kata sandi diganti',
                'answer_changed' => 'Pilihan atau kunci jawaban diganti',
                'login_succeeded' => 'Login berhasil',
                'login_failed' => 'Login gagal',
                'cancelled' => 'Dibatalkan',
                'check_in' => 'Check-in QR',
                'attendance' => 'Kehadiran dicatat',
                'completed' => 'Penilaian selesai',
                'escalated' => 'Dieskalasi ke HR',
                '2fa_enabled' => '2FA diaktifkan',
                '2fa_disabled' => '2FA dinonaktifkan',
                '2fa_reset' => '2FA direset admin',
                '2fa_recovery_used' => 'Kode pemulihan 2FA dipakai',
                '2fa_recovery_regenerated' => 'Kode pemulihan 2FA dibuat ulang',
                default => $state,
            }),
        ])->recordActions([
            Action::make('details')
                ->label('Lihat perubahan')
                ->authorize('viewAny', TrainingAuditEntry::class)
                ->modalSubmitAction(false)
                ->schema([
                    KeyValueEntry::make('before')->label('Sebelum')->placeholder('—'),
                    KeyValueEntry::make('after')->label('Sesudah')->placeholder('—'),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListTrainingAuditEntries::route('/')];
    }
}
