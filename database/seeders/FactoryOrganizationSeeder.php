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
            // Plant Division Organisation Chart, effective 1 July 2017.
            $structure = [
                'Manajemen Pabrik' => [
                    'President Director' => null,
                    'Plant Director' => 'President Director',
                ],
                'Technical Operation' => [
                    'Technical Operation' => 'Plant Director',
                    'Parenteral Prod.' => 'Technical Operation',
                    'LVP Plab' => 'Parenteral Prod.',
                    'LVP Softbag' => 'Parenteral Prod.',
                    'SVP' => 'Parenteral Prod.',
                    'Non Parenteral Prod.' => 'Technical Operation',
                    'ID' => 'Non Parenteral Prod.',
                    'MO' => 'Non Parenteral Prod.',
                    'EN' => 'Non Parenteral Prod.',
                    'Engineering' => 'Technical Operation',
                    'Utility' => 'Engineering',
                    'Maintenance' => 'Engineering',
                    'Supporting' => 'Engineering',
                ],
                'QMS' => [
                    'QMS' => 'Plant Director',
                    'QC' => 'QMS',
                    'Phys-Chem' => 'QC',
                    'Biological' => 'QC',
                    'QA' => 'QMS',
                    'GMP & Doc.' => 'QA',
                    'Validation' => 'QA',
                    'MPD' => 'QMS',
                    'Prod. & Process Dev.' => 'MPD',
                    'Material Dev.' => 'MPD',
                    'Compliance & PV' => 'QMS',
                    'Registration' => 'Compliance & PV',
                    'Complaint Handling' => 'Compliance & PV',
                    'Audit' => 'Compliance & PV',
                ],
                'General Operation' => [
                    'General Operation' => 'Plant Director',
                    'Legal & Env. Officer' => 'General Operation',
                    'Supply Chain' => 'General Operation',
                    'Logistic' => 'Supply Chain',
                    'Warehouse' => 'Supply Chain',
                    'HRD & GA' => 'General Operation',
                    'Recr. & Train. Dev. IR' => 'HRD & GA',
                    'General Service & HSE' => 'HRD & GA',
                ],
                'Finance & Acct.' => [
                    'Finance & Acct.' => 'Plant Director',
                    'Accounting' => 'Finance & Acct.',
                    'Finance' => 'Finance & Acct.',
                    'IT' => 'Finance & Acct.',
                ],
            ];

            $positions = [];
            foreach ($structure as $departmentName => $roles) {
                $department = Department::firstOrCreate(['name' => $departmentName]);
                foreach ($roles as $name => $parent) {
                    $positions[$name] = $department->positions()->firstOrCreate(
                        ['name' => $name],
                        ['reports_to_id' => $parent === null ? null : $positions[$parent]->id],
                    );
                }
            }

            // Attach the previous default root only when it has no superior and is not already above Plant Director.
            $management = $positions['Plant Director']->department;
            $legacyHead = $management->positions()->where('name', 'Plant Head')->whereNull('reports_to_id')->first();
            if ($legacyHead === null) {
                return;
            }

            $ancestors = [];
            $parent = $positions['Plant Director'];
            while ($parent !== null) {
                if ($parent->is($legacyHead) || isset($ancestors[$parent->id])) {
                    return;
                }
                $ancestors[$parent->id] = true;
                $parent = $parent->reportsTo;
            }

            $legacyHead->update(['reports_to_id' => $positions['Plant Director']->id]);
        });
    }
}
