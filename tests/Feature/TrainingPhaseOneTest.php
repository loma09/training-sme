<?php

namespace Tests\Feature;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource\Pages\SmeAttendance;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingMaterials;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Department;
use App\Models\SmeTrainingSession;
use App\Models\TrainingAuditEntry;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use App\Models\User;
use App\Notifications\MaterialReviewedNotification;
use App\Notifications\MaterialSubmittedNotification;
use App\Notifications\SmeRescheduledNotification;
use App\Notifications\TrainingAssignedNotification;
use App\Services\EmployeeDirectoryWorkbook;
use App\Services\TrainingTransitionWorkbook;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class TrainingPhaseOneTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_records_attendance_and_can_reschedule_twice_without_overwriting_history(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $hr = $this->employee(TrainingRole::HrAdmin);
        $sme = $this->employee(TrainingRole::Sme);
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today()]);
        $batch->syncAssignments([['sme_id' => $sme->id, 'member_id' => $this->employee(TrainingRole::Member)->id]]);
        $this->assertFalse(Gate::forUser($sme)->allows('submitMaterials', $batch));
        $this->actingAs($hr, 'web');
        $page = Livewire::test(SmeAttendance::class, ['record' => $batch->id]);

        for ($number = 1; $number <= 3; $number++) {
            $session = $batch->smeSessions()->where('number', $number)->sole();
            $page->callAction(TestAction::make('recordAttendance')->table($session), [
                'status' => SmeTrainingSession::ABSENT,
                'reason' => 'Tidak bertugas.',
            ])->assertHasNoActionErrors();
            $session->refresh();

            if ($number < 3) {
                $tomorrow = today()->addDay();
                $page->callAction(TestAction::make('reschedule')->table($session), [
                    'scheduled_on' => $tomorrow->toDateString(),
                ])->assertHasNoActionErrors();
                $page->assertActionHidden(TestAction::make('recordAttendance')->table($session->nextSession));
                $this->travelTo($tomorrow->addHours(10));
            } else {
                $page->assertActionHidden(TestAction::make('reschedule')->table($session));
                $page->assertSee('Perlu tindak lanjut HR');
            }
        }

        $this->assertSame(3, $batch->smeSessions()->where('status', SmeTrainingSession::ABSENT)->count());
        $this->assertSame(3, TrainingAuditEntry::where('subject_type', 'SmeTrainingSession')->where('operation', 'updated')->count());
    }

    public function test_excel_transition_import_rolls_back_on_unknown_member_and_preserves_online_attempts(): void
    {
        $member = $this->employee(TrainingRole::Member);
        $sme = $this->employee(TrainingRole::Sme);
        $hr = $this->employee(TrainingRole::HrAdmin);
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today()]);
        $assignment = $batch->assignments()->create(['sme_id' => $sme->id, 'member_id' => $member->id]);
        $assignment->attempts()->create(['number' => 1, 'score' => 71, 'answers' => []]);
        $this->actingAs($hr, 'web');
        $workbook = app(TrainingTransitionWorkbook::class);

        $invalid = $this->spreadsheet([[$member->email, 'Hadir', 85], ['other@example.test', 'Hadir', 90]]);
        try {
            $workbook->import($batch, $invalid);
            $this->fail('Expected the workbook to be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Baris 3', $exception->getMessage());
            $this->assertDatabaseCount('training_transition_records', 0);
        } finally {
            @unlink($invalid);
        }

        $valid = $this->spreadsheet([[$member->email, 'Hadir', 85]]);
        try {
            $this->assertSame(1, $workbook->import($batch, $valid));
            $this->assertSame(0, $workbook->import($batch, $valid));
        } finally {
            unlink($valid);
        }

        $this->assertSame('85.00', $assignment->transitionRecord->score);
        $this->assertSame(71, $assignment->latestAttempt->score);
        $this->get(route('admin.transition.template', $batch))->assertDownload("template-transisi-batch-{$batch->id}.xlsx");
        $this->get(route('admin.attendance.export', $batch))->assertDownload("kehadiran-sme-{$batch->id}.xlsx");
    }

    public function test_audit_trail_records_ip_address_and_login_events(): void
    {
        $member = $this->employee(TrainingRole::Member);

        $this->from('/member/login')
            ->post('/member/login', ['email' => $member->email, 'password' => 'wrong-password'])
            ->assertRedirect('/member/login');

        $failed = TrainingAuditEntry::query()->where('subject_type', 'Auth')->where('operation', 'login_failed')->sole();
        $this->assertSame($member->id, $failed->actor_id);
        $this->assertSame('127.0.0.1', $failed->ip_address);
        $this->assertSame($member->email, $failed->after['email']);

        $this->post('/member/login', ['email' => $member->email, 'password' => 'password'])
            ->assertRedirect('/member');

        $succeeded = TrainingAuditEntry::query()->where('subject_type', 'Auth')->where('operation', 'login_succeeded')->sole();
        $this->assertSame($member->id, $succeeded->actor_id);
        $this->assertSame('127.0.0.1', $succeeded->ip_address);
    }

    public function test_phase_one_email_notifications_are_sent_for_assignment_reschedule_and_material_review(): void
    {
        Notification::fake();
        Storage::fake('local');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $hr = $this->employee(TrainingRole::HrAdmin);
        $sme = $this->employee(TrainingRole::Sme);
        $member = $this->employee(TrainingRole::Member);

        $batch = TrainingBatch::create(['title' => 'GMP Dasar', 'scheduled_on' => today()]);
        $batch->syncAssignments([['sme_id' => $sme->id, 'member_id' => $member->id]]);

        Notification::assertSentTo($sme, TrainingAssignedNotification::class);
        Notification::assertSentTo($member, TrainingAssignedNotification::class);

        $this->actingAs($hr, 'web');
        $session = $batch->smeSessions()->sole();

        Livewire::test(SmeAttendance::class, ['record' => $batch->id])
            ->callAction(TestAction::make('recordAttendance')->table($session), [
                'status' => SmeTrainingSession::ABSENT,
                'reason' => 'Dinas luar',
            ])
            ->callAction(TestAction::make('reschedule')->table($session->fresh()), [
                'scheduled_on' => today()->addDay()->toDateString(),
            ])
            ->assertHasNoActionErrors();

        Notification::assertSentTo($sme, SmeRescheduledNotification::class);

        $session->nextSession->update(['status' => SmeTrainingSession::ATTENDED]);

        $this->actingAs($sme, 'web');
        $pdf = UploadedFile::fake()->createWithContent('materi.pdf', '%PDF-1.4 test');

        Livewire::test(TrainingMaterials::class, ['record' => $batch->id])
            ->callAction(TestAction::make('addMaterial')->table(), [
                'title' => 'Modul GMP',
                'document' => $pdf,
            ])
            ->assertHasNoActionErrors();

        Notification::assertSentTo($hr, MaterialSubmittedNotification::class);

        $material = $batch->materials()->sole();
        $this->actingAs($hr, 'web');

        Livewire::test(TrainingMaterials::class, ['record' => $batch->id])
            ->callAction(TestAction::make('rejectMaterial')->table($material), [
                'submission_token' => $material->submission_token,
                'review_note' => 'Tambahkan contoh kasus.',
            ])
            ->assertHasNoActionErrors();

        Notification::assertSentTo($sme, MaterialReviewedNotification::class);
        $this->assertSame(TrainingMaterial::REJECTED, $material->fresh()->status);
    }

    public function test_super_admin_can_import_employees_from_excel_and_hr_cannot(): void
    {
        $superAdmin = $this->employee(TrainingRole::SuperAdmin);
        $hr = $this->employee(TrainingRole::HrAdmin);

        $this->actingAs($hr, 'web')
            ->get(route('admin.users.template'))
            ->assertForbidden();

        $this->actingAs($superAdmin, 'web')
            ->get(route('admin.users.template'))
            ->assertDownload('template-master-karyawan.xlsx');

        $workbook = app(EmployeeDirectoryWorkbook::class);

        $invalid = $this->employeeSpreadsheet([
            ['EMP-001', 'Budi Santoso', 'budi@example.test', 'member', 'Produksi', 'Line A', 'missing@example.test', 'Rahasia12345!'],
        ]);

        try {
            $workbook->import($invalid);
            $this->fail('Expected invalid manager email to roll back import.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Baris 2', $exception->getMessage());
            $this->assertDatabaseMissing('users', ['email' => 'budi@example.test']);
        } finally {
            @unlink($invalid);
        }

        $valid = $this->employeeSpreadsheet([
            ['EMP-100', 'Siti Manager', 'siti@example.test', 'Atasan', 'Produksi', 'Line A', '', 'Rahasia12345!'],
            ['EMP-101', 'Andi Member', 'andi@example.test', 'member', 'Produksi', 'Line A', 'siti@example.test', 'Rahasia12345!'],
        ]);

        try {
            $this->assertSame(2, $workbook->import($valid));
        } finally {
            unlink($valid);
        }

        $manager = User::query()->where('email', 'siti@example.test')->sole();
        $member = User::query()->where('email', 'andi@example.test')->sole();

        $this->assertSame(TrainingRole::Manager, $manager->role);
        $this->assertTrue($member->must_change_password);
        $this->assertTrue($manager->must_change_password);
        $this->assertSame($manager->id, $member->manager_id);
        $this->assertSame('Produksi', $member->department->name);
        $this->assertSame('Line A', $member->team->name);
    }

    public function test_employee_import_previews_changes_and_preserves_existing_fields_when_blank(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->employee(TrainingRole::SuperAdmin), 'web');
        $department = Department::create(['name' => 'Produksi']);
        $team = $department->teams()->create(['name' => 'Shift A']);
        $position = $department->positions()->create(['name' => 'Operator']);
        $newPosition = $department->positions()->create(['name' => 'Teknisi']);
        $manager = $this->employee(TrainingRole::Manager);
        $member = $this->employee(TrainingRole::Member);
        $member->update([
            'department_id' => $department->id,
            'team_id' => $team->id,
            'position_id' => $position->id,
            'manager_id' => $manager->id,
            'employee_number' => 'E-101',
        ]);

        $path = $this->employeeSpreadsheet([
            ['', '', $member->email, '', '', '', '', '', 'Teknisi', '081234567890'],
            ['E-102', 'Pegawai Baru', 'new-import@example.test', 'member', 'Produksi', 'Shift A', '', 'Rahasia12345!', 'Operator', '081234567891'],
        ]);
        try {
            $file = UploadedFile::fake()->createWithContent('pegawai.xlsx', file_get_contents($path));
            $page = Livewire::test(ListUsers::class)->mountAction('importEmployees')
                ->set('mountedActions.0.data.workbook', $file);
            $wizard = $page->instance()->getSchema('mountedActionSchema0')->getComponents()[0];
            $page->call('callSchemaComponentMethod', $wizard->getKey(), 'nextStep', ['currentStepIndex' => 0])
                ->assertDispatched('next-wizard-step');
            $preview = $page->instance()->getSchema('mountedActionSchema0')
                ->getComponentByStatePath('employeeChangesPreview', withHidden: true);
            $entries = implode("\n", $preview->getState());
            $this->assertStringContainsString('jabatan dari Operator ke Teknisi', $entries);
            $this->assertStringContainsString('Pegawai Baru', $entries);
            $this->assertStringNotContainsString('Rahasia12345!', $entries);
            $this->assertSame($position->id, $member->fresh()->position_id);
            $this->assertDatabaseMissing('users', ['email' => 'new-import@example.test']);

            $page->call('callMountedAction')->assertHasNoActionErrors()->assertNotified('2 data karyawan diperbarui');
        } finally {
            unlink($path);
        }

        $member->refresh();
        $this->assertSame($newPosition->id, $member->position_id);
        $this->assertSame($manager->id, $member->manager_id);
        $this->assertSame($department->id, $member->department_id);
        $this->assertSame($team->id, $member->team_id);
        $this->assertSame('E-101', $member->employee_number);
        $this->assertSame(TrainingRole::Member, $member->role);
        $this->assertSame('081234567890', $member->whatsapp_number);
        $this->assertDatabaseHas('users', ['email' => 'new-import@example.test', 'position_id' => $position->id]);
    }

    public function test_workspace_dashboard_renders_and_removed_phase_status_route_is_not_found(): void
    {
        $department = Department::create(['name' => 'Produksi']);
        $hr = $this->employee(TrainingRole::HrAdmin);
        $sme = $this->employee(TrainingRole::Sme);
        $member = $this->employee(TrainingRole::Member);
        $member->update(['department_id' => $department->id]);

        $batch = TrainingBatch::create(['title' => 'GMP Steril', 'scheduled_on' => today(TrainingBatch::POST_TEST_TIMEZONE)]);
        $batch->syncAssignments([['sme_id' => $sme->id, 'member_id' => $member->id]]);
        $batch->materials()->create([
            'title' => 'Panduan Sterilisasi',
            'position' => 1,
            'pdf_path' => 'test.pdf',
            'version' => 1,
            'status' => TrainingMaterial::PENDING,
            'submitted_by_id' => $sme->id,
            'submitted_at' => now(),
        ]);

        $this->actingAs($hr, 'web');
        $this->get('/member/kelola')
            ->assertOk()
            ->assertSee('Ringkasan operasional training')
            ->assertSee('1 penugasan · 0 terjadwal')
            ->assertSee('Progres pelatihan per departemen')
            ->assertSee('Perlu tindakan')
            ->assertSee('Panduan Sterilisasi')
            ->assertSee('GMP Steril');
        $this->get('/member/kelola/status-fase')->assertNotFound();

        $this->actingAs($sme, 'web');
        $this->get('/member/kelola')
            ->assertOk()
            ->assertSee('Ringkasan pendampingan Anda')
            ->assertSee('1 penugasan · 0 terjadwal')
            ->assertSee('Progres peserta per batch')
            ->assertSee('GMP Steril');
        $this->get('/member/kelola/status-fase')->assertNotFound();

        $this->actingAs($this->employee(TrainingRole::SuperAdmin), 'web');
        $this->get('/admin')
            ->assertOk()
            ->assertSee('Ringkasan operasional training')
            ->assertSee('GMP Steril');
        $this->get('/admin/status-fase')->assertNotFound();
    }

    public function test_deactivated_accounts_cannot_log_in_or_use_the_admin_panel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $member = $this->employee(TrainingRole::Member);
        $hr = $this->employee(TrainingRole::HrAdmin);

        $this->assertTrue($hr->canAccessPanel(Filament::getPanel('workspace')));

        $member->deactivated_at = now();
        $member->save();
        $hr->deactivated_at = now();
        $hr->save();

        $this->assertFalse($hr->canAccessPanel(Filament::getPanel('workspace')));
        $this->from('/member/login')
            ->post('/member/login', ['email' => $member->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('web');

        $this->actingAs($member->fresh(), 'web')->get('/member')->assertRedirect(route('login'));
    }

    public function test_hr_can_correct_recorded_sme_attendance_with_a_reason_until_rescheduled(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $hr = $this->employee(TrainingRole::HrAdmin);
        $sme = $this->employee(TrainingRole::Sme);
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today()]);
        $batch->syncAssignments([['sme_id' => $sme->id, 'member_id' => $this->employee(TrainingRole::Member)->id]]);
        $session = $batch->smeSessions()->sole();
        $this->actingAs($hr, 'web');

        $page = Livewire::test(SmeAttendance::class, ['record' => $batch->id]);
        $page->assertActionHidden(TestAction::make('correctAttendance')->table($session));
        $page->callAction(TestAction::make('recordAttendance')->table($session), ['status' => SmeTrainingSession::ATTENDED]);

        $page->callAction(TestAction::make('correctAttendance')->table($session->fresh()), [
            'status' => SmeTrainingSession::ABSENT,
            'reason' => 'Salah klik, SME tidak datang.',
        ])->assertHasNoActionErrors();

        $session->refresh();
        $this->assertSame(SmeTrainingSession::ABSENT, $session->status);
        $this->assertSame('Salah klik, SME tidak datang.', $session->reason);
        $this->assertTrue(TrainingAuditEntry::where('subject_type', 'SmeTrainingSession')
            ->where('operation', 'updated')->get()
            ->contains(fn ($entry) => ($entry->after['reason'] ?? null) === 'Salah klik, SME tidak datang.'));

        $page->callAction(TestAction::make('reschedule')->table($session), ['scheduled_on' => today()->addDay()->toDateString()]);
        $page->assertActionHidden(TestAction::make('correctAttendance')->table($session->fresh()));
    }

    public function test_employee_import_rejects_non_manager_supervisors_self_role_changes_and_weak_passwords(): void
    {
        $superAdmin = $this->employee(TrainingRole::SuperAdmin);
        $other = $this->employee(TrainingRole::Member);
        $this->actingAs($superAdmin, 'web');
        $workbook = app(EmployeeDirectoryWorkbook::class);

        $cases = [
            'atasan harus akun berperan Atasan' => [['E-1', 'Baru', 'baru@example.test', 'member', '', '', $other->email, 'Rahasia12345!']],
            'peran akun Anda sendiri' => [['E-2', $superAdmin->name, $superAdmin->email, 'member', '', '', '', '']],
            '12' => [['E-3', 'Lemah', 'lemah@example.test', 'member', '', '', '', 'pendek']],
        ];

        foreach ($cases as $expected => $rows) {
            $path = $this->employeeSpreadsheet($rows);

            try {
                $workbook->import($path);
                $this->fail("Impor seharusnya ditolak: $expected");
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString($expected, $exception->getMessage());
            } finally {
                @unlink($path);
            }
        }

        $this->assertSame(TrainingRole::SuperAdmin, $superAdmin->fresh()->role);
        $this->assertDatabaseMissing('users', ['email' => 'baru@example.test']);
    }

    private function employeeSpreadsheet(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'test-employees-');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(EmployeeDirectoryWorkbook::COLUMNS));

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();

        return $path;
    }

    private function employee(TrainingRole $role): User
    {
        $employee = User::factory()->make();
        $employee->role = $role;
        $employee->save();

        return $employee;
    }

    private function spreadsheet(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'test-training-');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(TrainingTransitionWorkbook::COLUMNS));

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();

        return $path;
    }
}
