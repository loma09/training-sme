<?php

namespace App\Filament\Actions;

use App\Enums\TrainingRole;
use App\Filament\Resources\UserResource;
use App\Models\Department;
use App\Models\Position;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageEmployees
{
    public static function make(string $name = 'employees'): Action
    {
        return Action::make($name)->label('Karyawan')
            ->authorize(fn (Department|Position|User $record) => self::canManage($record))
            ->modalHeading(fn (Department|Position|User $record) => ($record instanceof User ? 'Bawahan langsung' : 'Karyawan').' · '.$record->name)
            ->modalSubmitActionLabel('Simpan penempatan')->modalCancelActionLabel('Batal')
            ->schema([
                Select::make('add')->label('Tambahkan karyawan')->multiple()->searchable()
                    ->placeholder('Cari nama atau NIK')
                    ->helperText(fn (Department|Position|User $record) => match (true) {
                        $record instanceof User => 'Pilih karyawan yang belum punya atasan. Atasan dapat melihat hasil training dan menilai bawahannya.',
                        $record instanceof Position => 'Pilih karyawan di departemen ini yang belum memiliki jabatan.',
                        default => 'Pilih karyawan yang belum memiliki departemen. Untuk pindah departemen, gunakan Edit karyawan.',
                    })
                    ->options(fn (Department|Position|User $record) => self::options($record, true)),
                Select::make('remove')->label('Keluarkan dari penempatan')->multiple()->searchable()
                    ->placeholder('Pilih nama yang ingin dikeluarkan')
                    ->helperText(fn (Department|Position|User $record) => match (true) {
                        $record instanceof User => 'Karyawan yang dipilih akan berstatus tanpa atasan langsung.',
                        $record instanceof Position => 'Hanya jabatan yang dikosongkan. Periksa kembali atasan langsung jika dibutuhkan.',
                        default => 'Lepaskan tim dan jabatan terlebih dahulu sebelum mengeluarkan karyawan dari departemen.',
                    })
                    ->options(fn (Department|Position|User $record) => self::options($record, false)),
            ])
            ->action(function (Department|Position|User $record, array $data, Action $action): void {
                DB::transaction(function () use ($record, $data, $action): void {
                    $ids = [...($data['add'] ?? []), ...($data['remove'] ?? [])];
                    $staff = User::whereKey($ids)
                        ->when($record instanceof User, fn ($query) => $query->orWhere('role', TrainingRole::Manager))
                        ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                    $unit = $record instanceof User ? $staff->get($record->id) : $record->newQuery()->lockForUpdate()->findOrFail($record->id);
                    abort_unless($unit && self::canManage($unit), 403);
                    $column = match (true) {
                        $unit instanceof Department => 'department_id',
                        $unit instanceof Position => 'position_id',
                        default => 'manager_id',
                    };
                    foreach (['add', 'remove'] as $field) {
                        $adding = $field === 'add';
                        $selected = $data[$field] ?? [];
                        $available = self::candidates($unit, $adding)->whereKey($selected)->pluck('id');
                        if ($available->count() !== count($selected)) {
                            throw ValidationException::withMessages([
                                "mountedActions.{$action->getNestingIndex()}.data.$field" => 'Penempatan berubah. Buka kembali daftar karyawan dan pilih ulang.',
                            ]);
                        }
                        foreach ($available as $id) {
                            $employee = $staff->get($id);
                            if ($unit instanceof User) {
                                Gate::authorize('update', $employee);
                                if ($adding) {
                                    UserResource::validateManagerChain($employee, $unit->id, $staff, $action, 'add');
                                }
                            }
                            $employee->$column = $adding ? $unit->id : null;
                            $employee->save();
                        }
                    }
                }, attempts: 3);
            })
            ->successNotificationTitle('Penempatan karyawan disimpan');
    }

    private static function canManage(Department|Position|User $record): bool
    {
        return Gate::allows('update', $record)
            && (! ($record instanceof User) || ($record->role === TrainingRole::Manager && ! $record->deactivated_at && $record->hasLoginAccount()));
    }

    private static function candidates(Department|Position|User $unit, bool $adding): Builder
    {
        $query = User::query()->whereNull('deactivated_at');
        if ($unit instanceof User) {
            return $query->whereKeyNot($unit->id)->where('manager_id', $adding ? null : $unit->id);
        }
        if ($unit instanceof Position) {
            return $query->where('department_id', $unit->department_id)
                ->where('position_id', $adding ? null : $unit->id);
        }

        return $query->where('department_id', $adding ? null : $unit->id)
            ->whereNull('team_id')->whereNull('position_id');
    }

    private static function options(Department|Position|User $unit, bool $adding): array
    {
        return self::candidates($unit, $adding)->orderBy('name')->get(['id', 'name', 'employee_number', 'role'])
            ->mapWithKeys(fn (User $user) => [$user->id => implode(' · ', array_filter([
                $user->name, $user->role?->label(), $user->employee_number ?: '#'.$user->id,
            ]))])->all();
    }
}
