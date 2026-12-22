<?php

namespace Tests\Feature;

use App\Enums\TrainingRole;
use App\Filament\Resources\DepartmentResource\Pages\ListDepartments;
use App\Filament\Resources\PositionResource\Pages\ListPositions;
use App\Filament\Resources\TrainingBatchResource\Pages\CreateTrainingBatch;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingResults;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Department;
use App\Models\Position;
use App\Models\Team;
use App\Models\TrainingAuditEntry;
use App\Models\TrainingBatch;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\FactoryEmployeeDemoSeeder;
use Database\Seeders\FactoryOrganizationSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class TrainingAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_batch_results_use_each_participants_latest_attempt_and_stay_within_the_batch(): void
    {
        $hr = $this->employee(TrainingRole::HrAdmin);
        $sme = $this->employee(TrainingRole::Sme);
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today()]);
        $otherBatch = TrainingBatch::create(['title' => 'K3', 'scheduled_on' => today()]);
        $passed = $batch->assignments()->create(['member_id' => $this->employee()->id, 'sme_id' => $sme->id]);
        $failed = $batch->assignments()->create(['member_id' => $this->employee()->id, 'sme_id' => $sme->id]);
        $untaken = $batch->assignments()->create(['member_id' => $this->employee()->id, 'sme_id' => $sme->id]);
        $other = $otherBatch->assignments()->create(['member_id' => $this->employee()->id, 'sme_id' => $sme->id]);
        $passed->attempts()->create(['number' => 1, 'score' => 40, 'answers' => []]);
        $passed->attempts()->create(['number' => 2, 'score' => 70, 'answers' => []]);
        $failed->attempts()->create(['number' => 1, 'score' => 60, 'answers' => []]);

        $this->actingAs($sme, 'web')->get("/member/kelola/batch-training/{$batch->id}/hasil")->assertOk();
        $this->actingAs($hr, 'web')->get("/member/kelola/batch-training/{$batch->id}/hasil")->assertOk();

        Livewire::test(TrainingResults::class, ['record' => $batch->id])
            ->assertCanSeeTableRecords([$passed, $failed, $untaken])
            ->assertCanNotSeeTableRecords([$other])
            ->filterTable('test_status', 'passed')
            ->assertCanSeeTableRecords([$passed])
            ->assertCanNotSeeTableRecords([$failed, $untaken]);
    }

    public function test_only_hr_can_extend_one_members_deadline_and_records_the_reason(): void
    {
        $this->travelTo(Carbon::parse('2027-01-21 10:00:00', 'Asia/Jakarta'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => '2027-01-17', 'post_test_due_on' => '2027-01-20']);
        $sme = $this->employee(TrainingRole::Sme);
        $member = $batch->assignments()->create(['member_id' => $this->employee()->id, 'sme_id' => $sme->id]);
        $other = $batch->assignments()->create(['member_id' => $this->employee()->id, 'sme_id' => $sme->id]);
        $action = TestAction::make('extendDeadline')->table($member);
        $this->actingAs($this->employee(TrainingRole::SuperAdmin), 'web');
        Livewire::test(TrainingResults::class, ['record' => $batch->id])->assertActionHidden($action);

        $hr = $this->employee(TrainingRole::HrAdmin);
        $this->actingAs($hr, 'web');
        $page = Livewire::test(TrainingResults::class, ['record' => $batch->id])
            ->filterTable('test_status', 'overdue')
            ->assertCanSeeTableRecords([$member, $other]);
        $page->callAction($action, ['post_test_extended_until' => '2027-01-23'])
            ->assertHasActionErrors(['post_test_extension_reason']);
        $page->fillForm(['post_test_extension_reason' => 'Peserta bertugas di luar lokasi.'])
            ->callMountedAction()->assertHasNoActionErrors();
        $page->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$member]);

        $this->assertSame('2027-01-23', $member->refresh()->post_test_extended_until->toDateString());
        $this->assertNull($other->refresh()->post_test_extended_until);
        $entry = TrainingAuditEntry::query()
            ->where('subject_type', 'TrainingAssignment')->where('subject_id', $member->id)->where('operation', 'updated')->sole();
        $this->assertEquals($hr->id, $entry->actor_id);
        $this->assertSame('Peserta bertugas di luar lokasi.', $entry->after['post_test_extension_reason']);
    }

    public function test_only_super_admin_can_visit_backup_page_and_download_route(): void
    {
        $this->withoutVite();
        $this->actingAs($this->employee(TrainingRole::HrAdmin), 'web');
        $this->get('/admin/backup')->assertForbidden();
        $this->get(route('admin.backups.download'))->assertForbidden();

        $this->actingAs($this->employee(TrainingRole::SuperAdmin), 'web');
        $this->get('/admin/backup')->assertOk()->assertSee('Backup terakhir');
    }

    public function test_hr_reads_accounts_and_super_admin_manages_them(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->employee(TrainingRole::HrAdmin), 'web');
        Livewire::test(ListUsers::class)->assertActionHidden('create');
        $this->actingAs($this->employee(TrainingRole::SuperAdmin), 'web');
        $department = Department::create(['name' => 'Produksi']);
        $otherDepartment = Department::create(['name' => 'Logistik']);
        $team = Team::create(['name' => 'Shift pagi', 'department_id' => $department->id]);
        $otherTeam = Team::create(['name' => 'Gudang', 'department_id' => $otherDepartment->id]);
        $manager = $this->employee(TrainingRole::Manager);
        $position = $department->positions()->create(['name' => 'Operator']);
        $form = [
            'name' => 'Peserta baru',
            'email' => 'peserta-baru@example.test',
            'employee_number' => 'K001',
            'password' => 'password-uji-aman',
            'department_id' => $department->id,
            'team_id' => $team->id,
            'position_id' => $position->id,
            'whatsapp_number' => '+6281200000000',
            'manager_id' => $manager->id,
            'role' => TrainingRole::Member->value,
        ];

        Livewire::test(ListUsers::class)->callAction('create', [
            ...$form, 'team_id' => $otherTeam->id,
        ])->assertHasActionErrors(['team_id']);
        Livewire::test(ListUsers::class)->callAction('create', $form)->assertHasNoActionErrors();

        $employee = User::whereEmail($form['email'])->firstOrFail();
        $this->assertTrue(Hash::check($form['password'], $employee->password));
        $this->assertTrue($employee->manager->is($manager));
        $this->assertTrue($employee->position->is($position));
        $this->assertSame('+6281200000000', $employee->whatsapp_number);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('edit')->table($employee), [
                'name' => 'Nama revisi', 'password' => '', 'department_id' => null, 'team_id' => null,
            ])->assertHasNoActionErrors();

        $this->assertNull($employee->refresh()->team_id);
        $this->assertNull($employee->position_id);
        $this->assertTrue(Hash::check($form['password'], $employee->password));
        $this->assertSame('Nama revisi', $employee->name);
    }

    public function test_super_admin_archives_unprovisioned_profiles_and_only_unused_master_data_can_be_deleted(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->employee(TrainingRole::SuperAdmin));
        $empty = Department::create(['name' => 'Departemen kosong']);
        $used = Department::create(['name' => 'Departemen terpakai']);
        $profile = User::create(['name' => 'Profil dummy', 'department_id' => $used->id]);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('toggleActive')->table($profile))->assertHasNoActionErrors();
        $this->assertNotNull($profile->fresh()->deactivated_at);
        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('toggleActive')->table($profile))->assertHasNoActionErrors();
        $this->assertNull($profile->fresh()->deactivated_at);

        Livewire::test(ListDepartments::class)
            ->assertActionHidden(TestAction::make('delete')->table($used))
            ->callAction(TestAction::make('delete')->table($empty))->assertHasNoActionErrors();
        $this->assertModelMissing($empty);
        $this->assertModelExists($used);

        $account = $this->employee();
        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('delete')->table($account))
            ->callAction(TestAction::make('delete')->table($profile))->assertHasNoActionErrors();
        $this->assertModelMissing($profile);
        $this->assertModelExists($account);
    }

    public function test_hr_can_delete_an_unused_position_from_the_department_hierarchy(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('workspace'));
        $this->actingAs($this->employee(TrainingRole::HrAdmin));
        $department = Department::create(['name' => 'Engineering']);
        $other = Department::create(['name' => 'QMS']);
        $lead = $department->positions()->create(['name' => 'Atasan']);
        $unused = $department->positions()->create(['name' => 'Cadangan', 'reports_to_id' => $lead->id]);

        Livewire::test(ListDepartments::class)
            ->assertSeeHtml('aria-label="Hapus jabatan Cadangan"')
            ->assertDontSeeHtml('aria-label="Hapus jabatan Atasan"')
            ->assertActionHidden('deletePosition', arguments: ['department' => $other->id, 'position' => $unused->id])
            ->callAction('deletePosition', arguments: ['department' => $department->id, 'position' => $unused->id])
            ->assertHasNoActionErrors();

        $this->assertModelMissing($unused);
        $this->assertModelExists($lead);
    }

    public function test_position_hierarchy_supports_reporting_across_departments_and_rejects_cycles(): void
    {
        $this->actingAs($this->employee(TrainingRole::HrAdmin), 'web');
        Filament::setCurrentPanel(Filament::getPanel('workspace'));
        $operations = Department::create(['name' => 'Produksi']);
        $quality = Department::create(['name' => 'Mutu']);
        $head = $operations->positions()->create(['name' => 'Kepala Produksi']);

        Livewire::test(ListPositions::class)
            ->callAction('create', ['department_id' => $quality->id, 'name' => 'Pengawas Mutu', 'reports_to_id' => $head->id])
            ->assertHasNoActionErrors();
        $supervisor = Position::where('name', 'Pengawas Mutu')->sole();
        $this->assertTrue($supervisor->reportsTo->is($head));

        Livewire::test(ListPositions::class)
            ->callAction(TestAction::make('edit')->table($head), ['reports_to_id' => $supervisor->id])
            ->assertHasActionErrors(['reports_to_id']);
        $this->assertNull($head->refresh()->reports_to_id);
        $this->get('/member/kelola/departemen')->assertOk();
    }

    public function test_employee_form_recommends_active_managers_in_the_parent_position(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->employee(TrainingRole::SuperAdmin), 'web');
        $department = Department::create(['name' => 'Produksi']);
        $parent = $department->positions()->create(['name' => 'Group Leader']);
        $position = $department->positions()->create(['name' => 'Operator', 'reports_to_id' => $parent->id]);
        $first = $this->employee(TrainingRole::Manager);
        $second = $this->employee(TrainingRole::Manager);
        $inactive = $this->employee(TrainingRole::Manager);
        foreach ([$first, $second, $inactive] as $manager) {
            $manager->update(['department_id' => $department->id, 'position_id' => $parent->id]);
        }
        $inactive->deactivated_at = now();
        $inactive->save();
        $other = $this->employee(TrainingRole::Manager);

        $page = Livewire::test(ListUsers::class)->mountAction('create')
            ->set('mountedActions.0.data.department_id', $department->id)
            ->set('mountedActions.0.data.position_id', $position->id);
        $select = $page->instance()->getSchema('mountedActionSchema0')->getComponentByStatePath('manager_id');
        $options = $select->getOptions();

        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_keys($options['Rekomendasi dari hirarki jabatan']));
        $this->assertArrayHasKey($other->id, $options['Atasan lain']);
        $this->assertArrayNotHasKey($inactive->id, $options['Atasan lain']);
    }

    public function test_factory_catalog_and_unprovisioned_employee_profiles_are_ready_to_use(): void
    {
        $this->seed(FactoryEmployeeDemoSeeder::class);
        $this->seed(FactoryEmployeeDemoSeeder::class);
        $operations = Department::where('name', 'Technical Operation')->sole();
        $operator = $operations->positions()->where('name', 'LVP Softbag')->sole();
        $this->assertSame('Parenteral Prod.', $operator->reportsTo->name);
        $director = $operations->positions()->where('name', 'Technical Operation')->sole()->reportsTo;
        $this->assertSame('Plant Director', $director->name);
        $this->assertSame('President Director', $director->reportsTo->name);
        $this->assertSame('QMS', Position::where('name', 'QC')->sole()->reportsTo->name);
        $this->assertSame('Supply Chain', Position::where('name', 'Warehouse')->sole()->reportsTo->name);
        $this->assertSame('Finance & Acct.', Position::where('name', 'IT')->sole()->reportsTo->name);
        $this->assertCount(5, Department::all());

        $profiles = User::where('employee_number', 'like', 'DEMO-PABRIK-%')->orderBy('employee_number')->get();
        $this->assertCount(5, $profiles);
        $this->assertTrue($profiles->every(fn (User $profile): bool => $profile->email === null && $profile->password === null));
        $this->assertTrue($profiles->first()->position->is($operator));

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->employee(TrainingRole::SuperAdmin), 'web');
        Livewire::test(ListUsers::class)->assertCanSeeTableRecords($profiles)->assertSee('Tanpa akun');
        Livewire::test(ListDepartments::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$operations])
            ->assertSeeHtml('<details class="org-department"')
            ->assertSee('Melapor ke Plant Director')
            ->assertSee('LVP Softbag')
            ->assertDontSee('Hierarki jabatan per departemen')
            ->searchTable('QMS')
            ->assertCanNotSeeTableRecords([$operations])
            ->assertDontSee('LVP Softbag');

        Filament::setCurrentPanel(Filament::getPanel('workspace'));
        $this->actingAs($this->employee(TrainingRole::HrAdmin), 'web');
        $sme = $this->employee(TrainingRole::Sme);
        Livewire::test(CreateTrainingBatch::class)
            ->fillForm([
                'title' => 'Batch uji',
                'scheduled_on' => today()->toDateString(),
                'assignments' => [['member_id' => $profiles->first()->id, 'sme_id' => $sme->id]],
            ])
            ->call('create')
            ->assertHasFormErrors(['assignments.0.member_id']);
    }

    public function test_factory_chart_preserves_existing_employee_positions(): void
    {
        $management = Department::create(['name' => 'Manajemen Pabrik']);
        $legacyHead = $management->positions()->create(['name' => 'Plant Head']);
        $operations = Department::create(['name' => 'Produksi']);
        $original = $operations->positions()->create(['name' => 'Operator Produksi', 'reports_to_id' => $legacyHead->id]);
        $employee = $this->employee();
        $employee->update(['department_id' => $operations->id, 'position_id' => $original->id]);

        $this->seed(FactoryOrganizationSeeder::class);
        $this->seed(FactoryOrganizationSeeder::class);

        $this->assertTrue($employee->fresh()->position->is($original));
        $this->assertTrue($original->fresh()->reportsTo->is($legacyHead));
        $this->assertSame('Plant Director', $legacyHead->fresh()->reportsTo->name);
    }

    private function employee(TrainingRole $role = TrainingRole::Member): User
    {
        $employee = User::factory()->make();
        $employee->role = $role;
        $employee->save();

        return $employee;
    }
}
