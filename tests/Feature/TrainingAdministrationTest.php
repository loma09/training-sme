<?php

namespace Tests\Feature;

use App\Enums\TrainingRole;
use App\Filament\Resources\PositionResource\Pages\ListPositions;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingResults;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Department;
use App\Models\Position;
use App\Models\Team;
use App\Models\TrainingAuditEntry;
use App\Models\TrainingBatch;
use App\Models\User;
use Carbon\Carbon;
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

        $this->actingAs($sme, 'web')->get("/member/kelola/batch-training/{$batch->id}/hasil")->assertForbidden();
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

    private function employee(TrainingRole $role = TrainingRole::Member): User
    {
        $employee = User::factory()->make();
        $employee->role = $role;
        $employee->save();

        return $employee;
    }
}
