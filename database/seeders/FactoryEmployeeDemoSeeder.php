<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FactoryEmployeeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(FactoryOrganizationSeeder::class);

        DB::transaction(function (): void {
            $employees = [
                ['DEMO-PABRIK-001', 'Ardi Pratama', 'Produksi', 'Operator Produksi'],
                ['DEMO-PABRIK-002', 'Nadia Putri', 'Produksi', 'Kepala Regu'],
                ['DEMO-PABRIK-003', 'Citra Lestari', 'QA / QC', 'Inspector QC'],
                ['DEMO-PABRIK-004', 'Raka Mahendra', 'Engineering & Maintenance', 'Teknisi Maintenance'],
                ['DEMO-PABRIK-005', 'Sinta Rahma', 'PPIC', 'Production Planner'],
            ];

            foreach ($employees as [$number, $name, $departmentName, $positionName]) {
                $department = Department::where('name', $departmentName)->sole();
                $position = $department->positions()->where('name', $positionName)->sole();

                User::firstOrCreate(
                    ['employee_number' => $number],
                    ['name' => $name, 'department_id' => $department->id, 'position_id' => $position->id],
                );
            }
        });
    }
}
