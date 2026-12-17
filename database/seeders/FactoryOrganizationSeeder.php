<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FactoryOrganizationSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $management = Department::firstOrCreate(['name' => 'Manajemen Pabrik']);
            $plantHead = $management->positions()->firstOrCreate(['name' => 'Plant Head']);

            $structure = [
                'Produksi' => [
                    'Production Manager' => null, 'Section Head Produksi' => 'Production Manager',
                    'Supervisor Produksi' => 'Section Head Produksi', 'Kepala Regu' => 'Supervisor Produksi',
                    'Admin Produksi' => 'Supervisor Produksi', 'Operator Produksi' => 'Kepala Regu',
                    'Helper Produksi' => 'Kepala Regu',
                ],
                'PPIC' => [
                    'PPIC Manager' => null, 'Supervisor PPIC' => 'PPIC Manager',
                    'Production Planner' => 'Supervisor PPIC', 'Inventory Controller' => 'Supervisor PPIC',
                ],
                'Warehouse & Logistics' => [
                    'Warehouse & Logistics Manager' => null, 'Supervisor Gudang' => 'Warehouse & Logistics Manager',
                    'Kepala Regu Gudang' => 'Supervisor Gudang', 'Operator Gudang' => 'Kepala Regu Gudang',
                    'Helper Gudang' => 'Kepala Regu Gudang',
                ],
                'QA / QC' => [
                    'QA / QC Manager' => null, 'Section Head QA' => 'QA / QC Manager',
                    'Supervisor QC' => 'QA / QC Manager', 'Inspector QC' => 'Supervisor QC',
                ],
                'Engineering & Maintenance' => [
                    'Engineering & Maintenance Manager' => null,
                    'Section Head Utility' => 'Engineering & Maintenance Manager',
                    'Supervisor Maintenance' => 'Engineering & Maintenance Manager',
                    'Teknisi Maintenance' => 'Supervisor Maintenance', 'Operator Utility' => 'Section Head Utility',
                ],
                'HSE / EHS' => [
                    'HSE Manager' => null, 'Supervisor HSE' => 'HSE Manager',
                    'Petugas K3' => 'Supervisor HSE', 'Petugas Lingkungan' => 'Supervisor HSE',
                ],
                'HRGA' => ['HRGA Manager' => null, 'Staf HRGA' => 'HRGA Manager'],
                'Finance / Accounting' => ['Finance Manager' => null, 'Staf Accounting' => 'Finance Manager'],
                'IT' => ['IT Manager' => null, 'IT Support' => 'IT Manager'],
                'Procurement / Purchasing' => ['Procurement Manager' => null, 'Staf Purchasing' => 'Procurement Manager'],
            ];

            foreach ($structure as $departmentName => $roles) {
                $department = Department::firstOrCreate(['name' => $departmentName]);
                $positions = [];
                foreach ($roles as $name => $parent) {
                    $positions[$name] = $department->positions()->firstOrCreate(
                        ['name' => $name],
                        ['reports_to_id' => $parent === null ? $plantHead->id : $positions[$parent]->id],
                    );
                }
            }
        });
    }
}
