<?php

namespace App\Services;

use App\Enums\TrainingRole;
use App\Models\Department;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

class EmployeeDirectoryWorkbook
{
    public const MAX_ROWS = 300;

    public const COLUMNS = ['nik', 'nama', 'email', 'peran', 'departemen', 'tim', 'email_atasan', 'kata_sandi_awal'];

    public function import(string $path): int
    {
        $rows = $this->read($path);

        return DB::transaction(function () use ($rows): int {
            Gate::authorize('create', User::class);

            $changed = 0;
            $usersByEmail = [];

            foreach ($rows as $email => $row) {
                $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
                $isNew = $user === null;

                if ($isNew && $row['password'] === null) {
                    throw new InvalidArgumentException("Baris {$row['line']}: kata_sandi_awal wajib diisi (minimal 12 karakter) untuk karyawan baru.");
                }

                $departmentId = null;
                $teamId = null;

                if ($row['department'] !== null) {
                    $department = Department::query()->firstOrCreate(['name' => $row['department']]);
                    $departmentId = $department->id;

                    if ($row['team'] !== null) {
                        $team = Team::query()->firstOrCreate([
                            'department_id' => $departmentId,
                            'name' => $row['team'],
                        ]);
                        $teamId = $team->id;
                    }
                }

                if ($row['nik'] !== null) {
                    $duplicateNik = User::query()
                        ->where('employee_number', $row['nik'])
                        ->when($user !== null, fn ($query) => $query->where('id', '!=', $user->id))
                        ->exists();

                    if ($duplicateNik) {
                        throw new InvalidArgumentException("Baris {$row['line']}: NIK {$row['nik']} sudah digunakan akun lain.");
                    }
                }

                $actor = auth()->user();
                if ($user !== null && $actor !== null && $user->is($actor) && $user->role !== $row['role']) {
                    throw new InvalidArgumentException("Baris {$row['line']}: peran akun Anda sendiri tidak boleh diubah lewat impor.");
                }

                if ($user?->role === TrainingRole::Manager && $row['role'] !== TrainingRole::Manager
                    && User::query()->where('manager_id', $user->id)->exists()) {
                    throw new InvalidArgumentException("Baris {$row['line']}: pindahkan bawahan ke atasan lain sebelum mengganti peran Atasan.");
                }

                $user ??= new User;
                $user->fill([
                    'employee_number' => $row['nik'],
                    'name' => $row['name'],
                    'email' => $email,
                    'department_id' => $departmentId,
                    'team_id' => $teamId,
                ]);
                if ($user->isDirty('department_id')) {
                    $user->position_id = null;
                }
                $user->role = $row['role'];

                if ($row['password'] !== null) {
                    $user->setEmployeePassword($row['password']);
                }

                if (! $user->exists || $user->isDirty()) {
                    $user->save();
                    $changed++;
                }

                $usersByEmail[$email] = $user;
            }

            foreach ($rows as $email => $row) {
                $user = $usersByEmail[$email];
                $managerId = null;

                if ($row['manager_email'] !== null) {
                    if ($row['manager_email'] === $email) {
                        throw new InvalidArgumentException("Baris {$row['line']}: karyawan tidak boleh menjadi atasan dirinya sendiri.");
                    }

                    $manager = $usersByEmail[$row['manager_email']]
                        ?? User::query()->whereRaw('LOWER(email) = ?', [$row['manager_email']])->first();

                    if ($manager === null || $manager->role !== TrainingRole::Manager) {
                        throw new InvalidArgumentException("Baris {$row['line']}: atasan harus akun berperan Atasan yang terdaftar.");
                    }

                    $visited = [$user->id => true];
                    for ($parent = $manager; $parent !== null; $parent = $parent->manager_id ? User::query()->find($parent->manager_id) : null) {
                        if (isset($visited[$parent->id])) {
                            throw new InvalidArgumentException("Baris {$row['line']}: hubungan atasan membentuk siklus.");
                        }

                        $visited[$parent->id] = true;
                    }

                    $managerId = $manager->id;
                }

                if ($user->manager_id !== $managerId) {
                    $user->manager_id = $managerId;
                    $user->save();
                }
            }

            return $changed;
        });
    }

    /**
     * @return array<string, array{line: int, nik: ?string, name: string, role: TrainingRole, department: ?string, team: ?string, manager_email: ?string, password: ?string}>
     */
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
                        if (array_slice($cells, 0, count(self::COLUMNS)) !== self::COLUMNS) {
                            throw new InvalidArgumentException('Kolom tidak sesuai. Unduh dan gunakan template master karyawan.');
                        }

                        continue;
                    }

                    [$nik, $name, $email, $roleRaw, $department, $team, $managerEmail, $password] = array_pad(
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

                    if ($nik === null && $name === null && $email === '' && $roleRaw === null) {
                        continue;
                    }

                    if (count($rows) >= self::MAX_ROWS) {
                        throw new InvalidArgumentException('Maksimal '.self::MAX_ROWS.' karyawan per file. Pecah file menjadi beberapa bagian.');
                    }

                    if ($name === null || mb_strlen($name) > 150) {
                        throw new InvalidArgumentException("Baris $line: nama wajib diisi (maksimal 150 karakter).");
                    }

                    if (($department !== null && mb_strlen($department) > 150) || ($team !== null && mb_strlen($team) > 150)) {
                        throw new InvalidArgumentException("Baris $line: nama departemen/tim maksimal 150 karakter.");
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
                    if ($role === null) {
                        throw new InvalidArgumentException("Baris $line: peran harus salah satu dari member, sme, hr_admin, manager, atau super_admin.");
                    }

                    if ($team !== null && $department === null) {
                        throw new InvalidArgumentException("Baris $line: departemen wajib diisi jika tim diisi.");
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
