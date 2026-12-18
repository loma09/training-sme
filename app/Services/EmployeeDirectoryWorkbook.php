<?php

namespace App\Services;

use App\Enums\TrainingRole;
use App\Models\Department;
use App\Models\Position;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

class EmployeeDirectoryWorkbook
{
    public const MAX_ROWS = 300;

    private const LEGACY_COLUMNS = ['nik', 'nama', 'email', 'peran', 'departemen', 'tim', 'email_atasan', 'kata_sandi_awal'];

    public const COLUMNS = [...self::LEGACY_COLUMNS, 'jabatan', 'whatsapp'];

    private const FIELD_LABELS = [
        'employee_number' => 'NIK',
        'name' => 'nama',
        'role' => 'peran',
        'department_id' => 'departemen',
        'team_id' => 'tim',
        'position_id' => 'jabatan',
        'manager_id' => 'atasan langsung',
        'whatsapp_number' => 'WhatsApp',
        'password' => 'kata sandi awal',
    ];

    public function import(string $path, ?array $reviewed = null): int
    {
        Gate::authorize('create', User::class);
        $rows = $this->read($path);

        return DB::transaction(function () use ($rows, $reviewed): int {
            $changes = $this->apply($rows, preview: false);
            if ($reviewed !== null && $reviewed !== $changes) {
                throw new InvalidArgumentException('Data berubah sejak pratinjau. Buka kembali impor dan periksa perubahan terbaru.');
            }

            return count($changes);
        }, attempts: 3);
    }

    public function preview(string $path): array
    {
        Gate::authorize('create', User::class);
        $rows = $this->read($path);

        // Run the same database constraints and relationship checks without persisting changes.
        DB::beginTransaction();
        try {
            return $this->apply($rows, preview: true);
        } finally {
            DB::rollBack();
        }
    }

    private function apply(array $rows, bool $preview): array
    {
        $usersByEmail = [];
        $details = [];

        foreach ($rows as $email => $row) {
            $line = $row['line'];
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            if ($user === null && $row['nik'] !== null) {
                $profile = User::query()->where('employee_number', $row['nik'])->whereNull('email')
                    ->whereNull('password')->lockForUpdate()->first();
                if ($profile !== null && ($row['name'] === null || strcasecmp($profile->name, $row['name']) !== 0)) {
                    throw new InvalidArgumentException("Baris $line: nama harus sama dengan profil tanpa akun untuk NIK {$row['nik']}.");
                }
                $user = $profile;
            }

            $isNew = $user === null;
            $activatingProfile = $user !== null && ! $user->hasLoginAccount();
            if (($isNew || $activatingProfile) && ($row['name'] === null || $row['role'] === null || $row['password'] === null)) {
                throw new InvalidArgumentException("Baris $line: nama, peran, dan kata_sandi_awal (minimal 12 karakter) wajib diisi untuk karyawan baru.");
            }

            $user ??= new User;
            $role = $row['role'] ?? $user->role;
            if ($user->exists && $user->is(auth()->user()) && $user->role !== $role) {
                throw new InvalidArgumentException("Baris $line: peran akun Anda sendiri tidak boleh diubah lewat impor.");
            }

            if ($user->role === TrainingRole::Manager && $role !== TrainingRole::Manager
                && User::query()->where('manager_id', $user->id)->exists()) {
                throw new InvalidArgumentException("Baris $line: pindahkan bawahan ke atasan lain sebelum mengganti peran Atasan.");
            }

            if ($row['nik'] !== null && User::query()->where('employee_number', $row['nik'])
                ->when($user->exists, fn ($query) => $query->whereKeyNot($user->id))->exists()) {
                throw new InvalidArgumentException("Baris $line: NIK {$row['nik']} sudah digunakan akun lain.");
            }

            $departmentId = $row['department'] === null ? $user->department_id
                : Department::query()->firstOrCreate(['name' => $row['department']])->id;
            $departmentChanged = $departmentId !== $user->department_id;
            if ($departmentId === null && ($row['team'] !== null || $row['position'] !== null)) {
                throw new InvalidArgumentException("Baris $line: isi departemen sebelum mengisi tim atau jabatan.");
            }

            $teamId = $departmentChanged ? null : $user->team_id;
            if ($row['team'] !== null) {
                $teamId = Team::query()->firstOrCreate(['department_id' => $departmentId, 'name' => $row['team']])->id;
            }

            $positionId = $departmentChanged ? null : $user->position_id;
            if ($row['position'] !== null) {
                $position = Position::query()->where('department_id', $departmentId)->where('name', $row['position'])->first();
                if ($position === null) {
                    throw new InvalidArgumentException("Baris $line: jabatan {$row['position']} belum ada di departemen tersebut. Tambahkan melalui menu Departemen dan Jabatan.");
                }
                $positionId = $position->id;
            }

            $user->fill([
                'employee_number' => $row['nik'] ?? $user->employee_number,
                'name' => $row['name'] ?? $user->name,
                'email' => $user->email ?? $email,
                'department_id' => $departmentId,
                'team_id' => $teamId,
                'position_id' => $positionId,
                'whatsapp_number' => $row['whatsapp'] ?? $user->whatsapp_number,
            ]);
            $user->role = $role;
            $fields = array_map(
                fn (string $field): string => $this->describeChange($user, $field, $isNew),
                array_keys(array_intersect_key($user->getDirty(), self::FIELD_LABELS)),
            );
            if ($row['password'] !== null) {
                $fields[] = self::FIELD_LABELS['password'];
                if (! $preview) {
                    $user->setEmployeePassword($row['password']);
                } elseif ($isNew || $activatingProfile) {
                    $user->password = once(fn (): string => Hash::make(Str::random(40)));
                }
            }

            if ($activatingProfile) {
                $fields[] = "Aktifkan akun untuk NIK {$user->employee_number}";
            }

            $details[$email] = ['name' => $user->name, 'email' => $email, 'new' => $isNew, 'fields' => $fields];

            if ($user->isDirty()) {
                $user->save();
            }
            $usersByEmail[$email] = $user;
        }

        foreach ($rows as $email => $row) {
            if ($row['manager_email'] === null) {
                continue;
            }

            $user = $usersByEmail[$email];
            $manager = $usersByEmail[$row['manager_email']]
                ?? User::query()->whereRaw('LOWER(email) = ?', [$row['manager_email']])->lockForUpdate()->first();
            $line = $row['line'];
            if ($manager === null || $manager->role !== TrainingRole::Manager || $manager->deactivated_at !== null) {
                throw new InvalidArgumentException("Baris $line: atasan harus akun berperan Atasan yang aktif dan terdaftar.");
            }

            $visited = [$user->id => true];
            for ($parent = $manager; $parent !== null; $parent = $parent->manager_id ? User::query()->find($parent->manager_id) : null) {
                if (isset($visited[$parent->id])) {
                    throw new InvalidArgumentException("Baris $line: hubungan atasan membentuk siklus.");
                }
                $visited[$parent->id] = true;
            }

            if ($user->manager_id !== $manager->id) {
                $user->manager_id = $manager->id;
                $details[$email]['fields'][] = $this->describeChange($user, 'manager_id', $details[$email]['new']);
                $user->save();
            }
        }

        $changes = [];
        foreach ($details as $detail) {
            if (! $detail['new'] && $detail['fields'] === []) {
                continue;
            }
            $status = $detail['new'] ? 'Akun baru' : 'Pembaruan';
            $fields = implode(', ', $detail['fields']);
            $changes[] = "{$detail['name']} ({$detail['email']}) — $status ($fields)";
        }

        return $changes;
    }

    private function describeChange(User $user, string $field, bool $isNew): string
    {
        $label = self::FIELD_LABELS[$field];
        $before = $this->displayValue($field, $user->getOriginal($field));
        $after = $this->displayValue($field, $user->getAttribute($field));

        return $isNew ? "$label $after" : "$label dari $before ke $after";
    }

    private function displayValue(string $field, mixed $value): string
    {
        if ($value === null) {
            return 'kosong';
        }

        return match ($field) {
            'role' => $value->label(),
            'department_id' => Department::query()->find($value)?->name ?? 'kosong',
            'team_id' => Team::query()->find($value)?->name ?? 'kosong',
            'position_id' => Position::query()->find($value)?->name ?? 'kosong',
            'manager_id' => User::query()->find($value)?->email ?? 'kosong',
            default => (string) $value,
        };
    }

    private function read(string $path): array
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $reader->open($path);
        $rows = [];
        $seenNiks = [];
        $line = 0;

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $cells = $row->toArray();

                    if ($line === 1) {
                        $columns = $cells;
                        while ($columns !== [] && $this->cleanText(end($columns)) === null) {
                            array_pop($columns);
                        }
                        if (! in_array($columns, [self::COLUMNS, self::LEGACY_COLUMNS], true)) {
                            throw new InvalidArgumentException('Kolom tidak sesuai. Unduh dan gunakan template master karyawan.');
                        }

                        continue;
                    }

                    [$nik, $name, $email, $roleRaw, $department, $team, $managerEmail, $password, $position, $whatsapp] = array_pad(
                        array_slice($cells, 0, count(self::COLUMNS)),
                        count(self::COLUMNS),
                        null,
                    );

                    $nik = $this->cleanText($nik);
                    $name = $this->cleanText($name);
                    $email = strtolower($this->cleanText($email) ?? '');
                    $roleRaw = $this->cleanText($roleRaw);
                    $department = $this->cleanText($department);
                    $team = $this->cleanText($team);
                    $managerEmail = $this->cleanText($managerEmail);
                    $managerEmail = $managerEmail !== null ? strtolower($managerEmail) : null;
                    $password = $this->cleanText($password);
                    $position = $this->cleanText($position);
                    $whatsapp = $this->cleanText($whatsapp);

                    if ($email === '' && array_filter($cells, fn (mixed $value): bool => $this->cleanText($value) !== null) === []) {
                        continue;
                    }

                    if (count($rows) >= self::MAX_ROWS) {
                        throw new InvalidArgumentException('Maksimal '.self::MAX_ROWS.' karyawan per file. Pecah file menjadi beberapa bagian.');
                    }

                    if (mb_strlen($name ?? '') > 150) {
                        throw new InvalidArgumentException("Baris $line: nama maksimal 150 karakter.");
                    }

                    if (max(mb_strlen($department ?? ''), mb_strlen($team ?? ''), mb_strlen($position ?? '')) > 150) {
                        throw new InvalidArgumentException("Baris $line: nama departemen, tim, dan jabatan maksimal 150 karakter.");
                    }

                    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || isset($rows[$email])) {
                        throw new InvalidArgumentException("Baris $line: email tidak valid atau muncul lebih dari sekali.");
                    }

                    if ($nik !== null) {
                        if (mb_strlen($nik) > 50 || isset($seenNiks[$nik])) {
                            throw new InvalidArgumentException("Baris $line: NIK tidak valid atau duplikat di dalam file.");
                        }

                        $seenNiks[$nik] = true;
                    }

                    $role = $this->parseRole($roleRaw);
                    if ($roleRaw !== null && $role === null) {
                        throw new InvalidArgumentException("Baris $line: peran harus salah satu dari member, sme, hr_admin, manager, atau super_admin.");
                    }

                    if ($whatsapp !== null && ! preg_match('/^\+?[0-9]{8,16}$/D', $whatsapp)) {
                        throw new InvalidArgumentException("Baris $line: nomor WhatsApp harus berisi 8–16 angka dengan awalan + opsional.");
                    }

                    if ($managerEmail !== null && ! filter_var($managerEmail, FILTER_VALIDATE_EMAIL)) {
                        throw new InvalidArgumentException("Baris $line: format email atasan tidak valid.");
                    }

                    if ($password !== null && (mb_strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0"))) {
                        throw new InvalidArgumentException("Baris $line: kata sandi awal 12–72 karakter.");
                    }

                    $rows[$email] = [
                        'line' => $line,
                        'nik' => $nik,
                        'name' => $name,
                        'role' => $role,
                        'department' => $department,
                        'team' => $team,
                        'manager_email' => $managerEmail,
                        'password' => $password,
                        'position' => $position,
                        'whatsapp' => $whatsapp,
                    ];
                }

                break;
            }
        } finally {
            $reader->close();
        }

        if ($rows === []) {
            throw new InvalidArgumentException('Belum ada baris karyawan yang diisi.');
        }

        return $rows;
    }

    private function cleanText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function parseRole(?string $value): ?TrainingRole
    {
        if ($value === null) {
            return null;
        }

        return match (strtolower($value)) {
            'super_admin', 'super admin' => TrainingRole::SuperAdmin,
            'hr_admin', 'hr admin', 'hr' => TrainingRole::HrAdmin,
            'sme' => TrainingRole::Sme,
            'member' => TrainingRole::Member,
            'manager', 'atasan' => TrainingRole::Manager,
            default => null,
        };
    }
}
