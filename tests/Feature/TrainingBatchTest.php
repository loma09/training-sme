<?php

namespace Tests\Feature;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource\Pages\CreateTrainingBatch;
use App\Filament\Resources\TrainingBatchResource\Pages\EditTrainingBatch;
use App\Filament\Resources\TrainingBatchResource\Pages\ListTrainingBatches;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingMaterials;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingModules;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingQuestions;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingResults;
use App\Models\Department;
use App\Models\SmeTrainingSession;
use App\Models\TrainingBatch;
use App\Models\TrainingCategory;
use App\Models\TrainingMaterial;
use App\Models\User;
use App\Services\TrainingQuestionPdfImport;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TrainingBatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_adds_a_team_once_without_replacing_existing_pairs_or_enrolling_the_mentor(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $department = Department::create(['name' => 'Produksi']);
        $team = $department->teams()->create(['name' => 'Line A']);
        $first = $this->user(TrainingRole::Member);
        $second = $this->user(TrainingRole::Member);
        $inactive = $this->user(TrainingRole::Member);
        $inactive->deactivated_at = now();
        $inactive->save();
        $mentor = $this->user(TrainingRole::Sme);
        $original = $this->user(TrainingRole::Sme);
        User::whereKey([$first->id, $second->id, $mentor->id, $inactive->id, $original->id])
            ->update(['department_id' => $department->id, 'team_id' => $team->id]);
        $action = TestAction::make('addTeam')->schemaComponent('assignments', 'form');
        $page = Livewire::test(CreateTrainingBatch::class)
            ->fillForm(['title' => 'Orientasi', 'scheduled_on' => today()->addDay()->toDateString(),
                'assignments' => [['member_id' => $first->id, 'sme_id' => $original->id]]])
            ->goToWizardStep(3)
            ->callAction($action, ['team_id' => $team->id, 'sme_id' => $mentor->id])
            ->assertHasNoActionErrors();
        $this->assertDatabaseCount('training_batches', 0);
        $this->assertCount(2, $page->get('data.assignments'));
        $page->goToWizardStep(4)->assertSee('Line A')->call('create')->assertHasNoFormErrors();
        $batch = TrainingBatch::sole();
        $this->assertEquals([$first->id => $original->id, $second->id => $mentor->id], $batch->assignments()->pluck('sme_id', 'member_id')->all());
    }

    public function test_direct_category_creation_preselects_the_category_in_the_batch_draft(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $page = Livewire::test(CreateTrainingBatch::class)
            ->callAction(TestAction::make('createOption')->schemaComponent('training_category_id', 'form'), ['name' => 'Kualitas'])
            ->assertHasNoActionErrors();
        $this->assertEquals(TrainingCategory::sole()->id, $page->get('data.training_category_id'));
        $this->assertDatabaseCount('training_batches', 0);
    }

    public function test_group_picker_can_combine_a_position_and_department_without_duplicates(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $dept = Department::create(['name' => 'QA']);
        $job = $dept->positions()->create(['name' => 'Inspektor']);
        $first = $this->user(TrainingRole::Member);
        $first->update(['department_id' => $dept->id, 'position_id' => $job->id]);
        $second = $this->user(TrainingRole::Member);
        $second->update(['department_id' => $dept->id]);
        $mentor = $this->user(TrainingRole::Sme);
        $page = Livewire::test(CreateTrainingBatch::class)
            ->fillForm(['title' => 'Uji', 'scheduled_on' => today()->addDay()->toDateString()])
            ->goToWizardStep(3)
            ->callAction(TestAction::make('addPosition')->schemaComponent('assignments', 'form'), ['position_id' => $job->id, 'sme_id' => $mentor->id])
            ->assertHasNoActionErrors();
        $this->assertEquals([$first->id], array_column($page->get('data.assignments'), 'member_id'));
        $page->callAction(TestAction::make('addDepartment')->schemaComponent('assignments', 'form'), ['department_id' => $dept->id, 'sme_id' => $mentor->id])
            ->assertHasNoActionErrors();
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_column($page->get('data.assignments'), 'member_id'));
    }

    public function test_batch_wizard_validates_each_step_and_restores_only_the_current_hr_draft(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $hr = auth()->user();
        $member = $this->user(TrainingRole::Member);
        $sme = $this->user(TrainingRole::Sme);
        Repeater::fake();

        Livewire::test(CreateTrainingBatch::class)
            ->assertWizardStepExists(4)
            ->goToNextWizardStep()->assertHasFormErrors(['title'])
            ->fillForm(['title' => 'Orientasi baru'])
            ->goToNextWizardStep()
            ->fillForm(['scheduled_on' => today()->addDays(3)->toDateString(), 'post_test_due_on' => today()->addDay()->toDateString()])
            ->goToWizardStep(3)->assertHasFormErrors(['post_test_due_on']);
        $this->assertDatabaseCount('training_batches', 0);

        $this->usePanel(TrainingRole::HrAdmin);
        Livewire::test(CreateTrainingBatch::class)->assertSet('data.title', null);
        $this->actingAs($hr);
        $page = Livewire::test(CreateTrainingBatch::class)
            ->assertSet('data.title', 'Orientasi baru')
            ->goToNextWizardStep()
            ->fillForm(['post_test_due_on' => null])
            ->goToWizardStep(3)
            ->fillForm(['assignments' => [['member_id' => $member->id, 'sme_id' => $sme->id]]])
            ->goToWizardStep(4)->assertHasNoFormErrors()
            ->assertSee($member->name)->assertSee('Setelah batch dibuat');
        $this->assertDatabaseCount('training_batches', 0);
        $page->call('create')->assertHasNoFormErrors();
        $batch = TrainingBatch::sole();
        $page->assertRedirect(route('filament.admin.resources.batch-training.view', ['record' => $batch]));
        Livewire::test(CreateTrainingBatch::class)->assertSet('data.title', null);
        $this->get("/member/kelola/batch-training/{$batch->id}/detail")->assertOk()
            ->assertSee('0 dari 5 tahap siap')->assertSee('1 peserta menunggu jadwal')
            ->assertSee('HR dapat mencatat kehadiran')->assertSee('Tanpa tenggat');
    }

    public function test_batch_detail_tracks_readiness_and_keeps_sme_rosters_separate(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $sme = $this->user(TrainingRole::Sme);
        $batch = TrainingBatch::create(['title' => 'Pemeliharaan', 'scheduled_on' => today(), 'post_test_by_module' => true]);
        $batch->syncAssignments([
            ['member_id' => $this->user(TrainingRole::Member)->id, 'sme_id' => $sme->id],
            ['member_id' => $this->user(TrainingRole::Member)->id, 'sme_id' => $this->user(TrainingRole::Sme)->id],
        ]);
        $batch->smeSessions()->update(['status' => SmeTrainingSession::ATTENDED]);
        $module = $batch->modules()->create(['title' => 'Dasar', 'position' => 1]);
        $batch->materials()->create(['title' => 'Panduan', 'position' => 1, 'pdf_path' => 'panduan.pdf',
            'training_module_id' => $module->id, 'status' => TrainingMaterial::APPROVED]);
        $url = "/member/kelola/batch-training/{$batch->id}/detail";
        $this->get($url)->assertOk()->assertSee('3 dari 4 tahap siap')
            ->assertSee('0 dari 2 peserta lulus')->assertSee('0 dari 1 modul memiliki soal')
            ->assertDontSee('Jadwal sosialisasi');
        $batch->materials()->update(['status' => TrainingMaterial::REJECTED]);
        $this->get($url)->assertOk()->assertSee('2 dari 4 tahap siap')->assertSee('1 materi perlu direvisi SME');
        $batch->materials()->update(['status' => TrainingMaterial::APPROVED]);
        $this->actingAs($sme);
        $this->get("/member/kelola/batch-training/{$batch->id}/detail")->assertOk()
            ->assertSee('0 dari 1 peserta lulus')->assertDontSee('Data transisi');
        $batch->archived_at = now();
        $batch->save();
        $this->get($url)->assertOk()->assertSee('Arsip batch')->assertDontSee('Persiapan training');
        $this->usePanel(TrainingRole::Sme);
        $this->get("/member/kelola/batch-training/{$batch->id}/detail")->assertNotFound();
    }

    public function test_hr_can_create_a_batch_and_assign_members_to_different_smes(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $firstSme = $this->user(TrainingRole::Sme);
        $secondSme = $this->user(TrainingRole::Sme);
        $firstMember = $this->user(TrainingRole::Member);
        $secondMember = $this->user(TrainingRole::Member);

        Repeater::fake();

        Livewire::test(CreateTrainingBatch::class)
            ->fillForm([
                'title' => 'Orientasi tim',
                'scheduled_on' => today()->addDay()->toDateString(),
                'assignments' => [
                    ['sme_id' => $firstSme->id, 'member_id' => $firstMember->id],
                    ['sme_id' => $secondSme->id, 'member_id' => $secondMember->id],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $batch = TrainingBatch::sole();
        $this->assertSame('Orientasi tim', $batch->title);
        foreach ([[$firstSme, $firstMember], [$secondSme, $secondMember]] as [$sme, $member]) {
            $this->assertDatabaseHas('training_assignments', [
                'training_batch_id' => $batch->id,
                'sme_id' => $sme->id,
                'member_id' => $member->id,
            ]);
        }
    }

    public function test_hr_cannot_assign_the_same_member_twice_or_use_a_manager_as_sme(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $manager = $this->user(TrainingRole::Manager);
        $sme = $this->user(TrainingRole::Sme);
        $member = $this->user(TrainingRole::Member);

        Repeater::fake();

        Livewire::test(CreateTrainingBatch::class)
            ->fillForm([
                'title' => 'Orientasi tim',
                'scheduled_on' => today()->addDay()->toDateString(),
                'assignments' => [
                    ['sme_id' => $manager->id, 'member_id' => $member->id],
                    ['sme_id' => $sme->id, 'member_id' => $member->id],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors([
                'assignments.0.sme_id',
                'assignments.0.member_id',
            ]);

        $this->assertDatabaseCount('training_batches', 0);
        $this->assertDatabaseCount('training_assignments', 0);
    }

    public function test_hr_can_change_the_sme_on_an_existing_assignment(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $member = $this->user(TrainingRole::Member);
        $replacement = $this->user(TrainingRole::Sme);
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today()]);
        $assignment = $batch->assignments()->create([
            'sme_id' => $this->user(TrainingRole::Sme)->id,
            'member_id' => $member->id,
        ]);

        Livewire::test(EditTrainingBatch::class, ['record' => $batch->id])
            ->fillForm([
                'assignments' => [['sme_id' => $replacement->id, 'member_id' => $member->id]],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals($replacement->id, $assignment->fresh()->sme_id);
    }

    public function test_super_admin_can_list_batches_but_only_hr_can_create_them(): void
    {
        $this->usePanel(TrainingRole::SuperAdmin);

        $this->get('/admin/batch-training')->assertOk();
        $this->get('/admin/batch-training/create')->assertForbidden();
    }

    public function test_hr_can_delete_a_draft_and_archive_a_batch_with_history(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $hr = auth()->user();
        $sme = $this->user(TrainingRole::Sme);
        $member = $this->user(TrainingRole::Member);
        $draft = TrainingBatch::create(['title' => 'Draft batch', 'scheduled_on' => today()]);
        $draft->syncAssignments([['member_id' => $member->id, 'sme_id' => $sme->id]]);
        $batch = TrainingBatch::create(['title' => 'Batch sudah dipakai', 'scheduled_on' => today()]);
        $assignment = $batch->assignments()->create(['member_id' => $member->id, 'sme_id' => $sme->id]);
        $assignment->attempts()->create(['number' => 1, 'score' => 80, 'answers' => []]);

        Livewire::test(ListTrainingBatches::class)
            ->assertActionHidden(TestAction::make('deleteDraft')->table($batch))
            ->callAction(TestAction::make('deleteDraft')->table($draft))->assertHasNoActionErrors()
            ->callAction(TestAction::make('archive')->table($batch))->assertHasNoActionErrors();
        $this->assertModelMissing($draft);
        $this->assertDatabaseMissing('training_assignments', ['training_batch_id' => $draft->id]);
        $this->assertNotNull($batch->fresh()->archived_at);
        $this->assertSame(80, $assignment->attempts()->sole()->score);
        $this->actingAs($member)->get(route('member.materials', $batch))->assertNotFound();

        $this->actingAs($hr);
        Livewire::test(ListTrainingBatches::class)
            ->callAction(TestAction::make('restore')->table($batch))->assertHasNoActionErrors();
        $this->assertNull($batch->fresh()->archived_at);
        $this->actingAs($member)->get(route('member.materials', $batch))->assertOk();
    }

    public function test_sme_can_read_only_the_results_of_their_assigned_participants(): void
    {
        $this->usePanel(TrainingRole::Sme);
        $sme = auth()->user();
        $outsider = $this->user(TrainingRole::Sme);
        $batch = TrainingBatch::create(['title' => 'Hasil peserta', 'scheduled_on' => today()]);
        $own = $batch->assignments()->create(['member_id' => $this->user(TrainingRole::Member)->id, 'sme_id' => $sme->id]);
        $other = $batch->assignments()->create(['member_id' => $this->user(TrainingRole::Member)->id, 'sme_id' => $outsider->id]);

        Livewire::test(TrainingResults::class, ['record' => $batch->id])
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$other])
            ->assertActionHidden(TestAction::make('extendDeadline')->table($own));
        $this->actingAs($this->user(TrainingRole::Sme))
            ->get('/member/kelola/batch-training/'.$batch->id.'/hasil')->assertNotFound();
    }

    public function test_sme_can_delete_unused_content_and_preserves_published_material_and_questions_with_attempts(): void
    {
        $this->usePanel(TrainingRole::Sme);
        $sme = auth()->user();
        $batch = TrainingBatch::create(['title' => 'Konten draft', 'scheduled_on' => today(), 'post_test_by_module' => true]);
        $assignment = $batch->assignments()->create(['member_id' => $this->user(TrainingRole::Member)->id, 'sme_id' => $sme->id]);
        $batch->smeSessions()->create(['sme_id' => $sme->id, 'number' => 1, 'scheduled_on' => today(), 'status' => SmeTrainingSession::ATTENDED]);
        $module = $batch->modules()->create(['title' => 'Modul dipakai', 'position' => 1, 'authored_by_id' => $sme->id]);
        $empty = $batch->modules()->create(['title' => 'Modul kosong', 'position' => 2, 'authored_by_id' => $sme->id]);
        $pending = $batch->materials()->create(['title' => 'Materi draft', 'position' => 1, 'pdf_path' => 'draft.pdf', 'status' => TrainingMaterial::PENDING, 'submitted_by_id' => $sme->id]);
        $approved = $batch->materials()->create(['title' => 'Materi terbit', 'position' => 2, 'pdf_path' => 'published.pdf', 'status' => TrainingMaterial::APPROVED, 'submitted_by_id' => $sme->id, 'training_module_id' => $module->id]);
        $question = $batch->questions()->create(['prompt' => 'Soal uji', 'choices' => ['A', 'B'], 'correct_index' => 0, 'position' => 1, 'training_module_id' => $module->id, 'authored_by_id' => $sme->id]);

        Livewire::test(TrainingMaterials::class, ['record' => $batch->id])
            ->assertActionHidden(TestAction::make('delete')->table($approved))
            ->callAction(TestAction::make('delete')->table($pending))->assertHasNoActionErrors();
        Livewire::test(TrainingModules::class, ['record' => $batch->id])
            ->assertActionHidden(TestAction::make('delete')->table($module))
            ->callAction(TestAction::make('delete')->table($empty))->assertHasNoActionErrors();
        $this->assertModelMissing($pending);
        $this->assertModelMissing($empty);

        $assignment->attempts()->create(['number' => 1, 'score' => 80, 'answers' => [], 'training_module_id' => $module->id]);
        Livewire::test(TrainingQuestions::class, ['record' => $batch->id])
            ->assertActionHidden(TestAction::make('delete')->table($question));
        $this->assertModelExists($approved);
        $this->assertModelExists($question);
    }

    public function test_removing_and_adding_a_member_preserves_the_assignment_identity(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $sme = $this->user(TrainingRole::Sme);
        $first = $this->user(TrainingRole::Member);
        $second = $this->user(TrainingRole::Member);
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today()]);
        $assignment = $batch->assignments()->create(['sme_id' => $sme->id, 'member_id' => $first->id]);

        Livewire::test(EditTrainingBatch::class, ['record' => $batch->id])
            ->fillForm(['assignments' => [['sme_id' => $sme->id, 'member_id' => $second->id]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSoftDeleted('training_assignments', ['id' => $assignment->id]);

        Livewire::test(EditTrainingBatch::class, ['record' => $batch->id])
            ->fillForm(['assignments' => [['sme_id' => $sme->id, 'member_id' => $first->id]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('training_assignments', [
            'id' => $assignment->id,
            'member_id' => $first->id,
            'deleted_at' => null,
        ]);
    }

    public function test_assigned_sme_uploads_and_revises_and_hr_controls_visibility(): void
    {
        $sme = $this->user(TrainingRole::Sme);
        $otherSme = $this->user(TrainingRole::Sme);
        $hr = $this->user(TrainingRole::HrAdmin);
        $member = $this->user(TrainingRole::Member);
        $disk = Storage::fake('local');
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today()]);
        $batch->assignments()->create(['sme_id' => $sme->id, 'member_id' => $member->id]);
        $batch->smeSessions()->create([
            'sme_id' => $sme->id, 'number' => 1, 'scheduled_on' => today(), 'status' => SmeTrainingSession::ATTENDED,
        ]);
        $module = $batch->modules()->create(['title' => 'Pengenalan', 'position' => 1]);
        $pdf = file_get_contents(database_path('fixtures/member-demo/pengantar.pdf'));
        $pageUrl = "/member/kelola/batch-training/{$batch->id}/materi";
        $this->withoutVite();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($otherSme, 'web')->get($pageUrl)->assertNotFound();
        $this->actingAs($sme, 'web');
        $page = Livewire::test(TrainingMaterials::class, ['record' => $batch->id]);

        $page->callAction(TestAction::make('addMaterial')->table(), [
            'title' => 'Panduan',
            'training_module_id' => $module->id,
            'document' => [UploadedFile::fake()->createWithContent('panduan.pdf', $pdf)],
        ])->assertHasNoActionErrors();

        $material = $batch->materials()->sole();
        $this->assertSame(TrainingMaterial::PENDING, $material->status);
        $this->assertSame($sme->id, $material->submitted_by_id);
        $this->assertSame($module->id, $material->training_module_id);
        $disk->assertExists($material->pdf_path);
        $previous = $material->pdf_path;
        $fileUrl = "/member/training/{$batch->id}/materi/{$material->id}/pdf";

        $this->actingAs($member, 'web')->get($fileUrl)->assertNotFound();
        $this->actingAs($hr, 'web');
        $this->get(route('admin.materials.preview', [$batch, $material->id]))->assertOk();
        Livewire::test(TrainingMaterials::class, ['record' => $batch->id])
            ->assertActionHidden(TestAction::make('addMaterial')->table())
            ->callAction(TestAction::make('rejectMaterial')->table($material), [
                'submission_token' => $material->submission_token,
                'review_note' => 'Tambahkan langkah pemeriksaan.',
            ])->assertHasNoActionErrors();

        $this->assertSame(TrainingMaterial::REJECTED, $material->refresh()->status);
        $this->assertSame('Tambahkan langkah pemeriksaan.', $material->review_note);
        $oldToken = $material->submission_token;

        $this->actingAs($sme, 'web');
        Livewire::test(TrainingMaterials::class, ['record' => $batch->id])
            ->callAction(TestAction::make('editMaterial')->table($material), [
                'title' => 'Panduan revisi',
                'document' => [UploadedFile::fake()->createWithContent('panduan-revisi.pdf', $pdf)],
            ])->assertHasNoActionErrors();

        $material->refresh();
        $this->assertSame('Panduan revisi', $material->title);
        $this->assertSame($module->id, $material->training_module_id);
        $this->assertSame(TrainingMaterial::PENDING, $material->status);
        $this->assertNotSame($oldToken, $material->submission_token);
        $disk->assertExists($material->pdf_path);
        $disk->assertExists($previous);
        $this->assertSame(2, $material->version);
        $this->assertDatabaseHas('training_material_versions', [
            'training_material_id' => $material->id,
            'version' => 1,
            'status' => TrainingMaterial::REJECTED,
            'pdf_path' => $previous,
        ]);

        $this->actingAs($hr, 'web');
        Livewire::test(TrainingMaterials::class, ['record' => $batch->id])
            ->callAction(TestAction::make('approveMaterial')->table($material), [
                'submission_token' => $oldToken,
            ])->assertNotified('Materi sudah berubah. Buka ulang sebelum menilai.');
        $this->assertSame(TrainingMaterial::PENDING, $material->refresh()->status);

        Livewire::test(TrainingMaterials::class, ['record' => $batch->id])
            ->callAction(TestAction::make('approveMaterial')->table($material), [
                'submission_token' => $material->submission_token,
            ])->assertHasNoActionErrors();

        $this->assertSame(TrainingMaterial::APPROVED, $material->refresh()->status);
        $this->assertSame($hr->id, $material->reviewed_by_id);
        $this->actingAs($member, 'web')->get($fileUrl)->assertOk();
    }

    public function test_only_attended_smes_can_manage_their_own_modules(): void
    {
        $this->withoutVite();
        $this->usePanel(TrainingRole::HrAdmin);
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today()]);
        $sme = $this->user(TrainingRole::Sme);
        $otherSme = $this->user(TrainingRole::Sme);
        $unassigned = $this->user(TrainingRole::Sme);
        foreach ([$sme, $otherSme] as $author) {
            $batch->assignments()->create(['sme_id' => $author->id, 'member_id' => $this->user(TrainingRole::Member)->id]);
        }

        Livewire::test(TrainingModules::class, ['record' => $batch->id])
            ->assertActionHidden(TestAction::make('addModule')->table());

        $url = "/member/kelola/batch-training/{$batch->id}/modul";
        $this->actingAs($unassigned, 'web')->get($url)->assertNotFound();
        $this->actingAs($sme, 'web');
        Livewire::test(TrainingModules::class, ['record' => $batch->id])
            ->assertActionHidden(TestAction::make('addModule')->table());

        foreach ([$sme, $otherSme] as $author) {
            $batch->smeSessions()->create([
                'sme_id' => $author->id, 'number' => 1, 'scheduled_on' => today(), 'status' => SmeTrainingSession::ATTENDED,
            ]);
        }

        $page = Livewire::test(TrainingModules::class, ['record' => $batch->id]);
        $page->callAction(TestAction::make('addModule')->table(), ['title' => 'Pengenalan', 'position' => 2])
            ->assertHasNoActionErrors();
        $module = $batch->modules()->sole();
        $this->assertSame($sme->id, $module->authored_by_id);

        $this->actingAs($otherSme, 'web');
        Livewire::test(TrainingModules::class, ['record' => $batch->id])
            ->assertActionHidden(TestAction::make('editModule')->table($module));

        $this->actingAs($sme, 'web');
        Livewire::test(TrainingModules::class, ['record' => $batch->id])
            ->callAction(TestAction::make('editModule')->table($module), ['title' => 'Dasar-dasar', 'position' => 1])
            ->assertHasNoActionErrors();
        $this->assertSame('Dasar-dasar', $module->refresh()->title);
    }

    public function test_hr_and_sme_can_participate_when_assigned_to_another_sme(): void
    {
        $this->withoutVite();
        $this->usePanel(TrainingRole::HrAdmin);
        $mentor = $this->user(TrainingRole::Sme);
        $staff = [$this->user(TrainingRole::HrAdmin), $this->user(TrainingRole::Sme)];
        Repeater::fake();

        Livewire::test(CreateTrainingBatch::class)
            ->fillForm([
                'title' => 'Orientasi pegawai',
                'scheduled_on' => today()->addDay()->toDateString(),
                'assignments' => array_map(fn (User $user): array => [
                    'member_id' => $user->id, 'sme_id' => $mentor->id,
                ], $staff),
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $batch = TrainingBatch::query()->sole();
        $url = route('member.materials', $batch);

        foreach ($staff as $learner) {
            $this->actingAs($learner, 'web')->get($url)->assertOk();
        }

        $this->actingAs($mentor, 'web')->get($url)->assertNotFound();
    }

    public function test_sme_can_author_questions_for_their_module_while_hr_can_only_read(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $hr = auth()->user();
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today(), 'post_test_by_module' => true]);
        $sme = $this->user(TrainingRole::Sme);
        $otherSme = $this->user(TrainingRole::Sme);
        foreach ([$sme, $otherSme] as $author) {
            $batch->assignments()->create(['sme_id' => $author->id, 'member_id' => $this->user(TrainingRole::Member)->id]);
            $batch->smeSessions()->create([
                'sme_id' => $author->id, 'number' => 1, 'scheduled_on' => today(), 'status' => SmeTrainingSession::ATTENDED,
            ]);
        }
        $module = $batch->modules()->create(['title' => 'Pengenalan', 'position' => 1, 'authored_by_id' => $sme->id]);
        $action = TestAction::make('addQuestion')->table();
        Repeater::fake();
        Livewire::test(TrainingQuestions::class, ['record' => $batch->id])->assertActionHidden($action);

        $this->actingAs($sme, 'web');
        foreach (['uploadHere' => [TrainingMaterials::class, 'addMaterial'], 'questionHere' => [TrainingQuestions::class, 'addQuestion']] as $link => [$page,$target]) {
            Livewire::test(TrainingModules::class, ['record' => $batch->id])
                ->assertActionVisible(TestAction::make($link)->table($module));
            Livewire::withQueryParams(['tableAction' => $target, 'tableActionArguments' => ['module' => $module->id]])
                ->test($page, ['record' => $batch->id])
                ->call('mountDefaultActions')
                ->assertSet('mountedActions.0.name', $target)
                ->assertActionDataSet(['training_module_id' => $module->id]);
        }
        $manager = Livewire::test(TrainingQuestions::class, ['record' => $batch->id]);

        $manager->callAction($action, [
            'training_module_id' => $module->id,
            'prompt' => 'Pilih jawaban',
            'options' => [['text' => 'Satu', 'correct' => true], ['text' => 'Dua', 'correct' => true]],
        ])->assertHasActionErrors(['options']);
        $this->assertDatabaseCount('training_questions', 0);

        $manager->call('unmountAction');
        $manager->callAction($action, [
            'training_module_id' => $module->id,
            'prompt' => 'Pilih jawaban',
            'options' => [['text' => 'Satu', 'correct' => false], ['text' => 'Dua', 'correct' => true]],
        ])->assertHasNoActionErrors();

        $question = $batch->questions()->sole();
        $this->assertSame(['Satu', 'Dua'], $question->choices);
        $this->assertSame(1, $question->correct_index);

        $manager->callAction(TestAction::make('editQuestion')->table($question), [
            'prompt' => 'Pertanyaan revisi',
            'options' => [['text' => 'Satu', 'correct' => true], ['text' => 'Dua', 'correct' => false]],
        ])->assertHasNoActionErrors();

        $this->assertSame('Pertanyaan revisi', $question->refresh()->prompt);
        $this->assertSame(0, $question->correct_index);
        $this->assertSame($module->id, $question->training_module_id);
        $this->assertSame($sme->id, $question->authored_by_id);

        $this->actingAs($otherSme, 'web');
        Livewire::test(TrainingQuestions::class, ['record' => $batch->id])->assertCanNotSeeTableRecords([$question]);

        $this->actingAs($hr, 'web');
        Livewire::test(TrainingQuestions::class, ['record' => $batch->id])
            ->assertCanSeeTableRecords([$question])
            ->assertActionHidden(TestAction::make('editQuestion')->table($question));
    }

    public function test_sme_imports_all_pdf_questions_into_one_module_post_test(): void
    {
        $this->usePanel(TrainingRole::Sme);
        $sme = auth()->user();
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today(), 'post_test_by_module' => true]);
        $batch->assignments()->create(['sme_id' => $sme->id, 'member_id' => $this->user(TrainingRole::Member)->id]);
        $batch->smeSessions()->create([
            'sme_id' => $sme->id, 'number' => 1, 'scheduled_on' => today(), 'status' => SmeTrainingSession::ATTENDED,
        ]);
        $batch->modules()->create(['title' => 'Pengenalan', 'position' => 1, 'authored_by_id' => $sme->id]);
        $secondModule = $batch->modules()->create(['title' => 'Praktik', 'position' => 2, 'authored_by_id' => $sme->id]);
        $drafts = (new TrainingQuestionPdfImport)->parse(<<<'TEXT'
            1. Pilih angka genap
            A. Satu
            B. Dua
            2. Pilih angka ganjil
            A. Tiga
            B. Empat
            Kunci Jawaban
            1. B
            TEXT);
        $this->mock(TrainingQuestionPdfImport::class)->shouldReceive('extract')->once()->andReturn($drafts);

        $page = Livewire::test(TrainingQuestions::class, ['record' => $batch->id])
            ->mountAction(TestAction::make('importPdf')->table())
            ->set('mountedActions.0.data.pdf', UploadedFile::fake()->create('soal.pdf', 10, 'application/pdf'));
        $wizard = $page->instance()->getSchema('mountedActionSchema0')->getComponents()[0];
        $page->call('callSchemaComponentMethod', $wizard->getKey(), 'nextStep', ['currentStepIndex' => 0])
            ->assertDispatched('next-wizard-step');

        $state = $page->get('mountedActions.0.data.drafts');
        [$first, $second] = array_keys($state);
        $secondOption = array_key_first($state[$second]['options']);
        $this->assertSame([false, true], array_column($state[$first]['options'], 'correct'));
        $this->assertSame([false, false], array_column($state[$second]['options'], 'correct'));
        $this->assertDatabaseCount('training_questions', 0);

        $page->call('callMountedAction')
            ->assertHasActionErrors(['training_module_id', "drafts.{$second}.options"]);
        $this->assertDatabaseCount('training_questions', 0);

        $page->set('mountedActions.0.data.training_module_id', $secondModule->id)
            ->set("mountedActions.0.data.drafts.{$second}.options.{$secondOption}.correct", true)
            ->call('callMountedAction')
            ->assertHasNoActionErrors();

        $questions = $batch->questions()->reorder('position')->get();
        $this->assertSame([$secondModule->id, $secondModule->id], $questions->pluck('training_module_id')->all());
        $this->assertSame([1, 0], $questions->pluck('correct_index')->all());
    }

    public function test_hr_participation_restricts_access_to_questions_for_that_batch(): void
    {
        $hr = $this->user(TrainingRole::HrAdmin);
        $reviewer = $this->user(TrainingRole::HrAdmin);
        $sme = $this->user(TrainingRole::Sme);
        $batch = TrainingBatch::create(['title' => 'Orientasi', 'scheduled_on' => today()]);
        $batch->assignments()->create(['sme_id' => $sme->id, 'member_id' => $hr->id]);

        $url = "/member/kelola/batch-training/{$batch->id}/soal";
        $this->actingAs($hr)->get($url)->assertForbidden();
        $this->actingAs($reviewer)->get($url)->assertOk();
    }

    public function test_assignment_rejects_an_inactive_participant(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $member = $this->user(TrainingRole::Member);
        $member->forceFill(['deactivated_at' => now()])->save();
        $sme = $this->user(TrainingRole::Sme);
        Repeater::fake();

        Livewire::test(CreateTrainingBatch::class)
            ->fillForm([
                'title' => 'QA',
                'scheduled_on' => today(TrainingBatch::POST_TEST_TIMEZONE)->addDay()->toDateString(),
                'assignments' => [['member_id' => $member->id, 'sme_id' => $sme->id]],
            ])->call('create')->assertHasErrors();

        $this->assertDatabaseCount('training_assignments', 0);
    }

    public function test_reassigning_all_members_to_one_sme_transfers_content(): void
    {
        $sme = $this->user(TrainingRole::Sme);
        $successor = $this->user(TrainingRole::Sme);
        $member = $this->user(TrainingRole::Member);
        $batch = TrainingBatch::create(['title' => 'QA', 'scheduled_on' => today()]);
        $batch->syncAssignments([['member_id' => $member->id, 'sme_id' => $sme->id]]);
        $module = $batch->modules()->create(['title' => 'Modul', 'position' => 1, 'authored_by_id' => $sme->id]);

        $batch->syncAssignments([['member_id' => $member->id, 'sme_id' => $successor->id]]);
        $batch->smeSessions()->where('sme_id', $successor->id)->sole()->update(['status' => SmeTrainingSession::ATTENDED]);
        $this->assertTrue($successor->can('editModule', [$batch, $module->refresh()]));
        $this->assertFalse($sme->can('editModule', [$batch, $module]));
    }

    public function test_published_material_remains_available_during_review(): void
    {
        $member = $this->user(TrainingRole::Member);
        $sme = $this->user(TrainingRole::Sme);
        $batch = TrainingBatch::create(['title' => 'QA', 'scheduled_on' => today()->subDay()]);
        $batch->assignments()->create(['member_id' => $member->id, 'sme_id' => $sme->id]);
        $material = $batch->materials()->create([
            'position' => 1, 'status' => TrainingMaterial::PENDING, 'version' => 2,
            'title' => 'Draf baru', 'pdf_path' => 'draft.pdf',
        ]);
        $material->versions()->create([
            'version' => 1, 'title' => 'Terbit', 'status' => TrainingMaterial::APPROVED, 'pdf_path' => 'published.pdf',
        ]);
        Storage::fake('local')->put('published.pdf', 'isi dari versi terbit');
        $url = "/member/training/{$batch->id}/materi/{$material->id}";
        $this->actingAs($member)->get("$url/pdf")->assertOk();
        $this->post("$url/selesai", ['version' => 1])->assertRedirect();
        $this->assertDatabaseHas('training_material_reads', ['training_material_id' => $material->id, 'version' => 1]);

        $material->update(['status' => TrainingMaterial::APPROVED]);
        $this->get("$url/pdf")->assertNotFound();
    }

    public function test_module_title_can_change_but_existing_attempts_lock_its_position(): void
    {
        $this->usePanel(TrainingRole::Sme);
        $sme = auth()->user();
        $member = $this->user(TrainingRole::Member);
        $batch = TrainingBatch::create(['title' => 'QA', 'scheduled_on' => today(), 'post_test_by_module' => true]);
        $batch->syncAssignments([['member_id' => $member->id, 'sme_id' => $sme->id]]);
        $batch->smeSessions()->sole()->update(['status' => SmeTrainingSession::ATTENDED]);
        $module = $batch->modules()->create(['title' => 'Modul', 'position' => 1, 'authored_by_id' => $sme->id]);
        $batch->assignments()->sole()->attempts()->create([
            'number' => 1, 'training_module_id' => $module->id, 'score' => 100, 'answers' => [],
        ]);

        $page = Livewire::test(TrainingModules::class, ['record' => $batch->id]);
        $page->assertActionHidden(TestAction::make('addModule')->table())
            ->callAction(TestAction::make('editModule')->table($module), ['title' => 'Judul baru', 'position' => 3])
            ->assertHasNoActionErrors();
        $this->assertSame(1, $module->refresh()->position);
        $this->assertSame('Judul baru', $module->title);
    }

    public function test_hr_can_recover_existing_orphaned_content_for_an_assigned_sme(): void
    {
        $this->usePanel(TrainingRole::HrAdmin);
        $hr = auth()->user();
        $previous = $this->user(TrainingRole::Sme);
        $successor = $this->user(TrainingRole::Sme);
        $outsider = $this->user(TrainingRole::Sme);
        $member = $this->user(TrainingRole::Member);
        $batch = TrainingBatch::create(['title' => 'QA', 'scheduled_on' => today(), 'post_test_by_module' => true]);
        $batch->syncAssignments([['member_id' => $member->id, 'sme_id' => $successor->id]]);
        $module = $batch->modules()->create(['title' => 'Modul lama', 'position' => 1, 'authored_by_id' => $previous->id]);
        $question = $batch->questions()->create([
            'prompt' => 'QA', 'choices' => ['A', 'B'], 'correct_index' => 0, 'position' => 1,
            'training_module_id' => $module->id, 'authored_by_id' => $previous->id,
        ]);
        $material = $batch->materials()->create([
            'position' => 1, 'title' => 'QA', 'pdf_path' => 'qa.pdf',
            'training_module_id' => $module->id, 'submitted_by_id' => $previous->id,
        ]);
        $action = TestAction::make('recoverContent')->table();
        $this->actingAs($successor);
        Livewire::test(TrainingModules::class, ['record' => $batch->id])->assertActionHidden($action);
        $this->assertFalse($successor->can('editModule', [$batch, $module]));

        $this->actingAs($hr);
        $page = Livewire::test(TrainingModules::class, ['record' => $batch->id])->assertActionVisible($action);
        $page->callAction($action, ['previous_owner' => $previous->id, 'successor' => $outsider->id])
            ->assertHasActionErrors(['successor']);
        $page->set('mountedActions.0.data.successor', $successor->id)
            ->call('callMountedAction')->assertHasNoActionErrors();
        $this->assertSame($successor->id, $module->refresh()->authored_by_id);
        $this->assertSame($successor->id, $question->refresh()->authored_by_id);
        $this->assertSame($successor->id, $material->refresh()->submitted_by_id);

        $batch->smeSessions()->sole()->update(['status' => SmeTrainingSession::ATTENDED]);
        $this->assertTrue($successor->can('editModule', [$batch, $module]));
        $this->assertTrue($successor->can('editQuestion', [$batch, $question]));
        $this->assertTrue($successor->can('reviseMaterial', [$batch, $material]));
    }

    private function usePanel(TrainingRole $role): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->user($role), 'web');
    }

    private function user(TrainingRole $role): User
    {
        $user = User::factory()->make();
        $user->role = $role;
        $user->save();

        return $user;
    }
}
