<?php

namespace Tests\Feature;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource\Pages\CreateTrainingBatch;
use App\Filament\Resources\TrainingBatchResource\Pages\EditTrainingBatch;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingMaterials;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingModules;
use App\Filament\Resources\TrainingBatchResource\Pages\TrainingQuestions;
use App\Models\SmeTrainingSession;
use App\Models\TrainingBatch;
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
