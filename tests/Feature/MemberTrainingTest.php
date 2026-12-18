<?php

namespace Tests\Feature;

use App\Enums\TrainingRole;
use App\Http\Middleware\MemberInertia;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use App\Models\User;
use App\Notifications\MemberPasswordResetLink;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MemberTrainingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_must_replace_the_temporary_password_before_accessing_training(): void
    {
        $this->withoutVite();
        $member = $this->user(TrainingRole::Member);
        $temporary = 'Awal!acak-untuk-member-01';
        $replacement = 'Latihan!12';
        $member->setEmployeePassword($temporary);
        $member->save();
        [$batch] = $this->training('Orientasi', $member);
        $setup = route('member.password.setup');

        $this->post('/member/login', ['email' => $member->email, 'password' => $temporary])->assertRedirect($setup);
        $this->get('/member')->assertRedirect($setup);
        $this->get(route('member.materials', $batch))->assertRedirect($setup);
        $this->post(route('member.submit', $batch))->assertRedirect($setup);
        $this->get($setup)->assertOk()->assertSee('PasswordSetup');
        $this->from($setup)->post($setup, ['password' => $temporary, 'password_confirmation' => $temporary])
            ->assertSessionHasErrors('password');
        $this->post($setup, ['password' => 'Latihan!1', 'password_confirmation' => 'Latihan!1'])
            ->assertSessionHasErrors('password');
        foreach (['latihan!12', 'Latihan!ab', 'Latihan 12'] as $invalid) {
            $this->post($setup, ['password' => $invalid, 'password_confirmation' => $invalid])
                ->assertSessionHasErrors('password');
        }
        $this->post($setup, ['password' => $replacement, 'password_confirmation' => $replacement])
            ->assertRedirect('/member');

        $this->assertFalse($member->refresh()->must_change_password);
        $this->get('/member')->assertOk();
        $this->post('/member/logout');
        $this->post('/member/login', ['email' => $member->email, 'password' => $temporary])->assertSessionHasErrors('email');
        $this->post('/member/login', ['email' => $member->email, 'password' => $replacement])->assertRedirect('/member');
        $this->get($setup)->assertRedirect('/member');
    }

    public function test_only_active_members_receive_a_single_use_password_reset_link(): void
    {
        config(['mail.default' => 'array']);
        Notification::fake();
        $member = $this->user(TrainingRole::Member);
        $member->setEmployeePassword('Kata-sandi-awal-mail-uji');
        $member->save();
        $admin = $this->user(TrainingRole::SuperAdmin);
        $inactive = $this->user(TrainingRole::Member);
        $inactive->forceFill(['deactivated_at' => now()])->save();
        $requestUrl = route('member.recovery.request');

        foreach ([$member->email, $admin->email, $inactive->email, 'unknown@example.test'] as $email) {
            $this->post($requestUrl, compact('email'))->assertRedirect($requestUrl)->assertSessionHas('reset_requested');
        }

        $type = MemberPasswordResetLink::class;
        Notification::assertSentToTimes($member, $type, 1);
        Notification::assertCount(1);
        $notification = Notification::sent($member, $type)->sole();
        $form = [
            'email' => $member->email,
            'token' => $notification->token,
            'password' => 'Belajar#12',
            'password_confirmation' => 'Belajar#12',
        ];

        $url = route('member.recovery.update');
        $this->post($url, array_replace($form, ['password' => 'Belajar#1', 'password_confirmation' => 'Belajar#1']))
            ->assertSessionHasErrors('password');
        $this->post($url, array_replace($form, ['password' => 'Belajar 12', 'password_confirmation' => 'Belajar 12']))
            ->assertSessionHasErrors('password');
        $this->post($url, $form)->assertRedirect(route('login'));
        $this->assertFalse($member->refresh()->must_change_password);
        $this->post($url, $form)->assertSessionHasErrors('email');
        $this->post('/member/login', ['email' => $member->email, 'password' => $form['password']])->assertRedirect('/member');
    }

    public function test_members_can_open_only_the_training_and_files_assigned_to_them(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        Storage::disk('local')->put('training/example.pdf', '%PDF-1.7 example');
        [$batch] = $this->training('Orientasi pemasok', $this->user(TrainingRole::Member));
        $member = $this->user(TrainingRole::Member);
        [$assigned] = $this->training('Penanganan dokumen', $member);
        $file = $assigned->materials()->create(['title' => 'Panduan', 'pdf_path' => 'training/example.pdf', 'position' => 1]);

        $this->get('/member')->assertRedirect('/member/login');
        $this->actingAs($member)->get('/member')->assertOk()
            ->assertSee('Penanganan dokumen')->assertDontSee('Orientasi pemasok');
        $this->get("/member/training/{$batch->id}")->assertNotFound();
        $this->get("/member/training/{$assigned->id}")->assertOk()->assertSee('Panduan');
        $this->get("/member/training/{$assigned->id}/materi/{$file->id}/pdf")->assertOk();
        $this->get("/member/training/{$batch->id}/materi/{$file->id}/pdf")->assertNotFound();
    }

    public function test_member_can_open_each_module_before_taking_the_final_post_test(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$batch] = $this->training('Pelatihan dengan modul', $member);
        $second = $batch->modules()->create(['title' => 'Pelaporan', 'position' => 2]);
        $first = $batch->modules()->create(['title' => 'Pengenalan', 'position' => 1]);
        $hidden = $batch->modules()->create(['title' => 'Draf materi', 'position' => 3]);
        $manual = $batch->materials()->create(['title' => 'Panduan lama', 'position' => 1, 'pdf_path' => 'training/old.pdf']);
        $example = $batch->materials()->create(['title' => 'Cara lapor', 'position' => 2, 'pdf_path' => 'training/report.pdf', 'training_module_id' => $second->id]);
        $intro = $batch->materials()->create(['title' => 'Bahaya kerja', 'position' => 3, 'pdf_path' => 'training/intro.pdf', 'training_module_id' => $first->id]);
        $draft = $batch->materials()->create([
            'title' => 'Belum diperiksa', 'position' => 4, 'pdf_path' => 'training/draft.pdf',
            'training_module_id' => $hidden->id, 'status' => TrainingMaterial::PENDING,
        ]);
        $batch->questions()->create(['prompt' => 'Pilih jawaban', 'choices' => ['A', 'B'], 'correct_index' => 0, 'position' => 1]);

        $url = "/member/training/{$batch->id}";
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request()),
        ];

        $this->actingAs($member)->get($url, $headers)->assertOk()
            ->assertJsonCount(3, 'props.modules')
            ->assertJsonPath('props.modules.0.title', 'Pengenalan')
            ->assertJsonPath('props.modules.1.title', 'Pelaporan')
            ->assertJsonPath('props.modules.2.title', 'Materi umum')
            ->assertJsonPath('props.modules.2.materials.0.id', $manual->id)
            ->assertJsonPath('props.selectedId', $intro->id)
            ->assertJsonPath('props.hasTest', true);

        $this->get("$url?materi={$example->id}", $headers)->assertOk()
            ->assertJsonPath('props.selectedId', $example->id);
        $this->get("$url?materi={$draft->id}", $headers)->assertNotFound();
        $this->get("$url/tes", $headers)->assertForbidden();
        Storage::fake('local');
        foreach ([$manual, $example, $intro] as $material) {
            Storage::disk('local')->put($material->pdf_path, '%PDF-1.7 example');
            $this->post("$url/materi/{$material->id}/selesai", ['version' => 1])->assertRedirect();
        }
        $this->get("$url/tes", $headers)->assertOk()->assertJsonPath('props.passScore', 70);
    }

    public function test_modules_keep_separate_attempts_and_only_all_passes_complete_the_batch(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$batch, $assignment] = $this->training('Batch dengan tes per modul', $member);
        $batch->update(['post_test_by_module' => true]);
        $first = $batch->modules()->create(['title' => 'Orientasi', 'position' => 1]);
        $second = $batch->modules()->create(['title' => 'Prosedur', 'position' => 2]);
        [$otherBatch] = $this->training('Batch lain', $member);
        $unrelated = $otherBatch->modules()->create(['title' => 'Di luar batch', 'position' => 1]);

        $questions = [];
        foreach ([$first, $second] as $module) {
            $questions[$module->id] = $batch->questions()->create([
                'training_module_id' => $module->id, 'prompt' => 'Pertanyaan '.$module->title,
                'choices' => ['A', 'B'], 'correct_index' => 0, 'position' => $module->position,
            ]);
        }
        $intro = $batch->materials()->create([
            'training_module_id' => $first->id, 'title' => 'Materi orientasi',
            'pdf_path' => 'training/intro.pdf', 'position' => 1,
        ]);

        $extra = $batch->materials()->create([
            'training_module_id' => $first->id, 'title' => 'Panduan tambahan',
            'pdf_path' => 'training/extra.pdf', 'position' => 2,
        ]);
        $procedure = $batch->materials()->create([
            'training_module_id' => $second->id, 'title' => 'Materi prosedur',
            'pdf_path' => 'training/procedure.pdf', 'position' => 3,
        ]);
        Storage::fake('local');
        foreach ([$intro, $extra, $procedure] as $material) {
            Storage::disk('local')->put($material->pdf_path, '%PDF-1.7 example');
        }

        $url = "/member/training/{$batch->id}";
        $firstUrl = "$url/modul/{$first->id}/tes";
        $secondUrl = "$url/modul/{$second->id}/tes";
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request()),
        ];
        $this->actingAs($member);
        $this->get("$url/tes")->assertNotFound();
        $this->get("$url/modul/{$unrelated->id}/tes")->assertNotFound();
        $this->get($url, $headers)
            ->assertJsonPath('props.modules.1.lockedBy', 'Orientasi')
            ->assertJsonCount(0, 'props.modules.1.materials');
        $this->get("$url?materi={$procedure->id}", $headers)->assertForbidden();
        $this->get("$url/materi/{$procedure->id}/pdf")->assertForbidden();
        $this->post("$url/materi/{$procedure->id}/selesai", ['version' => 1])->assertForbidden();
        $this->get($firstUrl, $headers)->assertForbidden();
        $this->post($firstUrl, ['answers' => [$questions[$first->id]->id => 0], 'attempt_token' => str_repeat('0', 64)])->assertForbidden();
        $this->get("$url/materi/{$intro->id}/pdf")->assertOk();
        $this->get($firstUrl, $headers)->assertForbidden();
        $this->post("$url/materi/{$intro->id}/selesai", ['version' => 1])->assertRedirect();
        $this->get($firstUrl, $headers)->assertForbidden();
        $this->post("$url/materi/{$extra->id}/selesai", ['version' => 1])->assertRedirect();
        $this->post("$url/materi/{$extra->id}/selesai", ['version' => 1])->assertRedirect();
        $this->assertDatabaseCount('training_material_reads', 2);
        $this->get($firstUrl, $headers)->assertJsonCount(1, 'props.questions')
            ->assertJsonPath('props.moduleTitle', 'Orientasi');
        $this->get($secondUrl, $headers)->assertForbidden();
        $this->post($secondUrl, ['answers' => [$questions[$second->id]->id => 0], 'attempt_token' => str_repeat('0', 64)])->assertForbidden();

        $this->postAttempt($firstUrl, ['answers' => [$questions[$second->id]->id => 0]])->assertSessionHasErrors('answers');
        $this->postAttempt($firstUrl, ['answers' => [$questions[$first->id]->id => 1]])->assertRedirect($firstUrl);
        $this->get($secondUrl, $headers)->assertForbidden();
        $this->postAttempt($firstUrl, ['answers' => [$questions[$first->id]->id => 0]])->assertRedirect($firstUrl);
        $this->post($firstUrl, ['answers' => [$questions[$first->id]->id => 0], 'attempt_token' => str_repeat('0', 64)])->assertConflict();
        $this->get($url, $headers)->assertJsonPath('props.moduleProgress.passed', 1)
            ->assertJsonPath('props.moduleProgress.total', 2)
            ->assertJsonPath('props.modules.0.testHref', route('member.module.test', [$batch, $first]));
        $this->get('/member?status=failed', $headers)->assertJsonPath('props.trainings.0.id', $batch->id);
        $this->get('/member?status=passed', $headers)->assertJsonCount(0, 'props.trainings');

        $this->get("$url/materi/{$procedure->id}/pdf")->assertOk();
        $this->get($secondUrl, $headers)->assertForbidden();
        $this->post("$url/materi/{$procedure->id}/selesai", ['version' => 1])->assertRedirect();
        $procedure->update(['version' => 2]);
        $this->get($secondUrl, $headers)->assertForbidden();
        $this->post("$url/materi/{$procedure->id}/selesai", ['version' => 1])->assertSessionHasErrors('version');
        $this->post("$url/materi/{$procedure->id}/selesai", ['version' => 2])->assertRedirect();
        $this->get($secondUrl, $headers)->assertJsonPath('props.remaining', 3);
        $this->postAttempt($secondUrl, ['answers' => [$questions[$second->id]->id => 0]])->assertRedirect($secondUrl);
        $this->get($secondUrl, $headers)->assertJsonPath('props.latest.number', 1)
            ->assertJsonPath('props.latest.score', 100);
        $this->assertSame('passed', $assignment->fresh()->postTestStatus($batch->fresh()));
        $this->get('/member?status=passed', $headers)->assertJsonPath('props.trainings.0.id', $batch->id);
    }

    public function test_legacy_post_test_can_move_only_before_any_attempt_and_only_to_its_own_module(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$batch] = $this->training('Batch lama', $member);
        [$other, $otherAssignment] = $this->training('Batch lama dengan nilai', $member);
        $target = $batch->modules()->create(['title' => 'Modul tujuan', 'position' => 1]);
        $foreign = $other->modules()->create(['title' => 'Modul batch lain', 'position' => 1]);
        $question = $batch->questions()->create(['prompt' => 'Pertanyaan lama', 'choices' => ['A', 'B'], 'correct_index' => 0, 'position' => 1]);

        try {
            $batch->enableModulePostTests($foreign->id);
            $this->fail('Soal tidak boleh dipindahkan ke batch lain.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('training_module_id', $exception->errors());
        }

        $otherAssignment->attempts()->create(['number' => 1, 'score' => 70, 'answers' => []]);
        $otherAssignment->delete();
        try {
            $other->enableModulePostTests($foreign->id);
            $this->fail('Riwayat peserta yang dihapus tetap harus melindungi format tes lama.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('training_module_id', $exception->errors());
        }

        $batch->enableModulePostTests($target->id);
        $this->assertTrue($batch->post_test_by_module);
        $this->assertSame($target->id, $question->fresh()->training_module_id);
        $this->assertFalse($other->fresh()->post_test_by_module);
        $this->assertDatabaseCount('training_attempts', 1);
    }

    public function test_scheduled_training_is_visible_but_only_opens_at_midnight_wib(): void
    {
        $this->travelTo(Carbon::parse('2027-01-19 16:59:59', 'UTC'));
        $member = $this->user(TrainingRole::Member);
        [$batch] = $this->training('Training besok', $member);
        $batch->update(['scheduled_on' => '2027-01-20', 'post_test_by_module' => true]);
        $module = $batch->modules()->create(['title' => 'Pengenalan', 'position' => 1]);
        $material = $batch->materials()->create([
            'training_module_id' => $module->id,
            'title' => 'Panduan',
            'pdf_path' => 'training/panduan.pdf',
            'source_path' => 'training/panduan.pptx',
            'position' => 1,
        ]);
        $question = $batch->questions()->create([
            'training_module_id' => $module->id, 'prompt' => 'Pilih jawaban',
            'choices' => ['A', 'B'], 'correct_index' => 0, 'position' => 1,
        ]);
        Storage::fake('local');
        Storage::disk('local')->put($material->pdf_path, '%PDF-1.7');
        Storage::disk('local')->put($material->source_path, 'PowerPoint');
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request())];
        $url = "/member/training/{$batch->id}";
        $materialUrl = "$url/materi/{$material->id}";
        $testUrl = "$url/modul/{$module->id}/tes";
        $answers = ['answers' => [$question->id => 0]];

        $this->actingAs($member)->get('/member', $headers)->assertOk()
            ->assertJsonPath('props.trainings.0.status', 'scheduled')
            ->assertJsonCount(0, 'props.featuredTrainings');
        $this->get('/member?status=scheduled', $headers)->assertJsonCount(1, 'props.trainings');
        $this->get('/member?status=untaken', $headers)->assertJsonCount(0, 'props.trainings');
        $this->get($url, $headers)->assertOk()
            ->assertJsonPath('props.batch.upcoming', true)
            ->assertJsonPath('props.batch.scheduled', '20 Januari 2027')
            ->assertJsonCount(0, 'props.modules');
        $this->get("$url?materi={$material->id}", $headers)->assertForbidden();
        $this->get("$materialUrl/pdf")->assertForbidden();
        $this->get("$materialUrl/powerpoint")->assertForbidden();
        $this->post("$materialUrl/selesai", ['version' => 1])->assertForbidden();
        $this->get($testUrl, $headers)->assertForbidden();
        $this->post($testUrl, $answers)->assertForbidden();
        $this->assertDatabaseCount('training_material_reads', 0);
        $this->assertDatabaseCount('training_attempts', 0);

        $this->travelTo(Carbon::parse('2027-01-19 17:00:00', 'UTC'));
        $this->get('/member', $headers)->assertJsonPath('props.trainings.0.status', 'untaken')
            ->assertJsonPath('props.featuredTrainings.0.id', $batch->id);
        $this->get($url, $headers)->assertJsonPath('props.batch.upcoming', false)
            ->assertJsonPath('props.selectedId', $material->id);
        $this->get("$materialUrl/pdf")->assertOk();
        $this->get($testUrl, $headers)->assertForbidden();
        $this->post("$materialUrl/selesai", ['version' => 1])->assertRedirect();
        $this->get($testUrl, $headers)->assertJsonPath('props.questions.0.id', $question->id);
        $this->postAttempt($testUrl, $answers)->assertRedirect($testUrl);
    }

    public function test_post_test_closes_at_midnight_wib_but_the_material_stays_accessible(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$batch, $assignment] = $this->training('Pelatihan dengan tenggat', $member);
        $batch->update(['post_test_due_on' => '2027-01-20']);
        $question = $batch->questions()->create(['prompt' => 'Pilih jawaban', 'choices' => ['A', 'B'], 'correct_index' => 0, 'position' => 1]);
        $assignment->attempts()->create(['number' => 1, 'score' => 0, 'answers' => []]);
        $file = $batch->materials()->create(['title' => 'Panduan', 'pdf_path' => 'training/example.pdf', 'position' => 1]);
        Storage::fake('local')->put($file->pdf_path, '%PDF-1.7 example');
        $url = "/member/training/{$batch->id}";
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request()),
        ];

        $this->travelTo(Carbon::parse('2027-01-20 16:59:59', 'UTC'));
        $this->actingAs($member)->post("$url/materi/{$file->id}/selesai", ['version' => 1])->assertRedirect();
        $this->actingAs($member)->get("$url/tes", $headers)->assertOk()
            ->assertJsonPath('props.deadlinePassed', false)
            ->assertJsonCount(1, 'props.questions');

        $this->travelTo(Carbon::parse('2027-01-20 17:00:00', 'UTC'));
        $this->get("$url/tes", $headers)->assertOk()
            ->assertJsonPath('props.deadlinePassed', true)
            ->assertJsonCount(0, 'props.questions');
        $this->post("$url/tes", ['answers' => [$question->id => 0], 'attempt_token' => str_repeat('0', 64)])->assertSessionHasErrors('answers');
        $this->assertDatabaseCount('training_attempts', 1);
        $this->get("$url/materi/{$file->id}/pdf")->assertOk();
        $this->get('/member?status=overdue', $headers)->assertJsonPath('props.trainings.0.status', 'overdue');
        $this->get('/member?status=failed', $headers)->assertJsonCount(0, 'props.trainings');

        $assignment->forceFill(['post_test_extended_until' => '2027-01-21'])->save();
        $this->get('/member?status=overdue', $headers)->assertJsonCount(0, 'props.trainings');
        $this->get("$url/tes", $headers)->assertJsonPath('props.deadlinePassed', false)
            ->assertJsonPath('props.postTestDue', '21 Januari 2027');
        $this->postAttempt("$url/tes", ['answers' => [$question->id => 0]])->assertRedirect("$url/tes");
        $this->travelTo(Carbon::parse('2027-01-22', 'UTC'));
        $this->get('/member?status=passed', $headers)->assertJsonPath('props.trainings.0.status', 'passed');
    }

    public function test_score_and_attempt_limit_are_enforced_on_the_server(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$batch, $assignment] = $this->training('Training A', $member);
        $questions = [];
        for ($i = 0; $i < 10; $i++) {
            $questions[] = $batch->questions()->create([
                'prompt' => 'Pertanyaan '.($i + 1),
                'choices' => ['Benar', 'Salah'],
                'correct_index' => 0,
                'position' => $i + 1,
            ])->id;
        }

        $this->actingAs($member);
        $url = "/member/training/{$batch->id}/tes";
        $fail = array_fill_keys($questions, 1);
        $pass = array_fill_keys($questions, 0);
        foreach (array_slice($questions, 7) as $id) {
            $pass[$id] = 1;
        }

        $this->postAttempt($url, ['answers' => [$questions[0] => 0]])->assertSessionHasErrors('answers');
        $this->assertDatabaseCount('training_attempts', 0);
        $this->postAttempt($url, ['answers' => $fail])->assertRedirect($url);
        $this->postAttempt($url, ['answers' => $pass])->assertRedirect($url);
        $this->post($url, ['answers' => $pass, 'attempt_token' => str_repeat('0', 64)])->assertStatus(409);
        $this->assertDatabaseHas('training_attempts', ['training_assignment_id' => $assignment->id, 'number' => 2, 'score' => 70]);

        [$other, $otherAssignment] = $this->training('Training B', $member);
        $question = $other->questions()->create(['prompt' => 'Tes ulang', 'choices' => ['A', 'B'], 'correct_index' => 0, 'position' => 1]);
        $otherUrl = "/member/training/{$other->id}/tes";

        for ($i = 0; $i < 3; $i++) {
            $this->postAttempt($otherUrl, ['answers' => [$question->id => 1]])->assertRedirect($otherUrl);
        }
        $this->post($otherUrl, ['answers' => [$question->id => 0], 'attempt_token' => str_repeat('0', 64)])->assertStatus(409);
        $this->assertDatabaseHas('training_attempts', ['training_assignment_id' => $otherAssignment->id, 'number' => 3, 'score' => 0]);
    }

    public function test_member_pages_return_react_components_without_answer_keys(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$batch] = $this->training('Pelatihan internal', $member);
        $batch->questions()->create([
            'prompt' => 'Pilih jawaban',
            'choices' => ['Satu', 'Dua'],
            'correct_index' => 1,
            'position' => 1,
        ]);

        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request()),
        ];

        $this->actingAs($member)
            ->get('/member', $headers)
            ->assertJsonPath('component', 'Library')
            ->assertJsonPath('props.trainings.0.title', 'Pelatihan internal');

        $this->get("/member/training/{$batch->id}/tes", $headers)
            ->assertJsonPath('component', 'Test')
            ->assertJsonPath('props.questions.0.prompt', 'Pilih jawaban')
            ->assertJsonMissingPath('props.questions.0.correct_index');
    }

    public function test_member_library_filters_by_the_latest_attempt_and_sorts_by_training_date(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$passed, $passedSeat] = $this->training('Batch lulus', $member);
        [$failed, $failedSeat] = $this->training('Batch belum lulus', $member);
        [$untaken] = $this->training('Batch belum tes', $member);
        [, $otherSeat] = $this->training('Batch member lain', $this->user(TrainingRole::Member));
        $passed->update(['scheduled_on' => today()->subDays(3)]);
        $failed->update(['scheduled_on' => today()->subDay()]);
        $passedSeat->attempts()->create(['number' => 1, 'score' => 50, 'answers' => []]);
        $passedSeat->attempts()->create(['number' => 2, 'score' => 70, 'answers' => []]);
        $failedSeat->attempts()->create(['number' => 1, 'score' => 69, 'answers' => []]);
        $otherSeat->attempts()->create(['number' => 1, 'score' => 100, 'answers' => []]);

        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request()),
        ];

        $this->actingAs($member)
            ->get('/member?sort=oldest', $headers)
            ->assertJsonPath('props.trainings.0.id', $passed->id)
            ->assertJsonPath('props.trainings.2.id', $untaken->id);

        $this->get('/member', $headers)->assertJsonPath('props.trainings.0.id', $untaken->id);
        $this->get('/member?status=passed', $headers)->assertJsonCount(1, 'props.trainings')
            ->assertJsonPath('props.trainings.0.id', $passed->id);
        $this->get('/member?status=failed', $headers)->assertJsonCount(1, 'props.trainings')
            ->assertJsonPath('props.trainings.0.id', $failed->id);
        $this->get('/member?status=untaken', $headers)->assertJsonCount(1, 'props.trainings')
            ->assertJsonPath('props.trainings.0.id', $untaken->id);
    }

    public function test_library_carousel_lists_only_untaken_trainings_with_accessible_materials(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$older, $olderSeat] = $this->training('Training belum dimulai', $member);
        [$newer, $newerSeat] = $this->training('Training baru', $member);
        [$completed, $completedSeat] = $this->training('Training sudah lulus', $member);
        [$failed, $failedSeat] = $this->training('Training sudah dicoba', $member);
        [$unreleased] = $this->training('Training menunggu materi', $member);
        [$other] = $this->training('Penugasan orang lain', $this->user(TrainingRole::Member));
        $older->update(['scheduled_on' => today()->subDay()]);
        foreach ([$older, $newer, $completed, $failed, $unreleased, $other] as $batch) {
            $batch->materials()->create([
                'title' => 'PDF', 'pdf_path' => 'training/sample.pdf', 'position' => 1,
                'status' => $batch->is($unreleased) ? TrainingMaterial::PENDING : TrainingMaterial::APPROVED,
            ]);
        }
        $completedSeat->attempts()->create(['number' => 1, 'score' => 100, 'answers' => []]);
        $failedSeat->attempts()->create(['number' => 1, 'score' => 0, 'answers' => []]);

        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request())];
        $this->actingAs($member)->get('/member', $headers)->assertOk()
            ->assertJsonCount(2, 'props.featuredTrainings')
            ->assertJsonPath('props.featuredTrainings.0.id', $newer->id)
            ->assertJsonPath('props.featuredTrainings.1.id', $older->id)
            ->assertJsonPath('props.featuredTrainings.0.cover', route('member.pdf', [$newer, $newer->materials()->sole()->id]));

        foreach ([$newerSeat, $olderSeat] as $seat) {
            $seat->attempts()->create(['number' => 1, 'score' => 100, 'answers' => []]);
        }
        $this->get('/member', $headers)->assertOk()->assertJsonCount(0, 'props.featuredTrainings');
    }

    public function test_library_highlight_resumes_the_first_unfinished_module(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$batch, $assignment] = $this->training('Training tiga modul', $member);
        $batch->update([
            'scheduled_on' => today(TrainingBatch::POST_TEST_TIMEZONE)->subDay(),
            'post_test_by_module' => true,
        ]);
        foreach (range(1, 3) as $number) {
            $modules[$number] = $batch->modules()->create(['title' => "Modul $number", 'position' => $number]);
            $materials[$number] = $batch->materials()->create([
                'title' => "Materi $number", 'position' => $number, 'pdf_path' => 'training/sample.pdf',
                'training_module_id' => $modules[$number]->id, 'status' => TrainingMaterial::APPROVED,
            ]);
        }

        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request())];
        $this->actingAs($member)->get('/member', $headers)
            ->assertJsonCount(1, 'props.featuredTrainings')
            ->assertJsonPath('props.featuredTrainings.0.nextModuleTitle', 'Modul 1')
            ->assertJsonPath('props.featuredTrainings.0.resume', false);

        $assignment->attempts()->create(['number' => 1, 'training_module_id' => $modules[1]->id, 'score' => 100, 'answers' => []]);
        $this->get('/member', $headers)
            ->assertJsonCount(1, 'props.featuredTrainings')
            ->assertJsonPath('props.featuredTrainings.0.nextModuleTitle', 'Modul 2')
            ->assertJsonPath('props.featuredTrainings.0.moduleProgress.passed', 1)
            ->assertJsonPath('props.featuredTrainings.0.resume', true)
            ->assertJsonPath('props.featuredTrainings.0.cover', route('member.pdf', [$batch, $materials[2]->id]))
            ->assertJsonPath('props.featuredTrainings.0.href', route('member.materials', ['batch' => $batch, 'materi' => $materials[2]->id]));
        $this->get('/member?status=untaken', $headers)->assertJsonCount(0, 'props.featuredTrainings');

        $materials[2]->update(['status' => TrainingMaterial::PENDING]);
        $this->get('/member', $headers)->assertJsonCount(0, 'props.featuredTrainings');
        $materials[2]->update(['status' => TrainingMaterial::APPROVED]);
        $assignment->attempts()->create(['number' => 2, 'training_module_id' => $modules[2]->id, 'score' => 80, 'answers' => []]);
        $this->get('/member', $headers)->assertJsonPath('props.featuredTrainings.0.nextModuleTitle', 'Modul 3');

        $batch->update(['post_test_due_on' => today(TrainingBatch::POST_TEST_TIMEZONE)->subDay()]);
        $this->get('/member', $headers)->assertJsonCount(0, 'props.featuredTrainings');
        $batch->update(['post_test_due_on' => null]);
        $assignment->attempts()->create(['number' => 3, 'training_module_id' => $modules[3]->id, 'score' => 75, 'answers' => []]);
        $this->get('/member', $headers)->assertJsonCount(0, 'props.featuredTrainings');
    }

    public function test_changed_quiz_rejects_answers_from_an_older_revision(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$batch, $assignment] = $this->training('Orientasi', $member);
        $question = $batch->questions()->create([
            'prompt' => 'Pilih jawaban',
            'choices' => ['Satu', 'Dua'],
            'correct_index' => 0,
            'position' => 1,
        ]);
        $url = "/member/training/{$batch->id}/tes";
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request()),
        ];

        $this->actingAs($member);
        $revision = $this->get($url, $headers)->json('props.quizRevision');
        $question->update(['correct_index' => 1]);

        $this->post($url, [
            'answers' => [$question->id => 0],
            'quiz_revision' => $revision,
            'attempt_token' => $this->attemptTokenFor($url),
        ])->assertSessionHasErrors('quiz_revision');
        $this->assertDatabaseCount('training_attempts', 0);

        $this->post($url, [
            'answers' => [$question->id => 1],
            'quiz_revision' => $this->get($url, $headers)->json('props.quizRevision'),
            'attempt_token' => $this->attemptTokenFor($url),
        ])->assertRedirect($url);
        $this->assertDatabaseHas('training_attempts', ['training_assignment_id' => $assignment->id, 'score' => 100]);
    }

    public function test_replaying_the_same_online_submission_does_not_consume_another_attempt(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$batch, $assignment] = $this->training('Audit', $member);
        $question = $batch->questions()->create([
            'prompt' => 'Soal asli', 'choices' => ['A', 'B'], 'correct_index' => 0, 'position' => 1,
        ]);
        $url = route('member.test', $batch);
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request()),
        ];
        $this->actingAs($member);
        $test = $this->get($url, $headers);
        $data = [
            'answers' => [$question->id => 1],
            'quiz_revision' => $test->json('props.quizRevision'),
            'attempt_token' => $test->json('props.attemptToken'),
        ];

        $this->postJson($url, ['answers' => $data['answers']])
            ->assertUnprocessable()->assertJsonValidationErrors('attempt_token');
        $this->postJson($url, [...$data, 'attempt_token' => str_repeat('0', 64)])
            ->assertUnprocessable()->assertJsonValidationErrors('attempt_token');
        $this->assertSame(0, $assignment->attempts()->count());
        $this->post($url, $data)->assertRedirect($url);
        $this->post($url, $data)->assertRedirect($url);
        $this->assertSame(1, $assignment->attempts()->count());
        $this->assertSame('Soal asli', $assignment->attempts()->sole()->question_snapshot[0]['prompt']);

        $data['attempt_token'] = $this->get($url, $headers)->json('props.attemptToken');
        $this->post($url, $data)->assertRedirect($url);
        $this->assertSame(2, $assignment->attempts()->count());
    }

    public function test_search_and_filter_include_training_beyond_the_first_page(): void
    {
        $member = $this->user(TrainingRole::Member);
        [$older, $finished] = $this->training('Arsip 100% selesai', $member);
        $older->update(['scheduled_on' => today()->subDays(60)]);
        $finished->attempts()->create(['number' => 1, 'score' => 80, 'answers' => []]);
        for ($index = 0; $index < 12; $index++) {
            $this->training("Pelatihan $index", $member);
        }

        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request()),
        ];
        $this->actingAs($member)->get('/member', $headers)
            ->assertJsonPath('props.pagination.total', 13)
            ->assertJsonPath('props.passedCount', 1);
        $this->get('/member?status=passed&q=100%25', $headers)
            ->assertJsonPath('props.pagination.total', 1)
            ->assertJsonPath('props.trainings.0.title', $older->title);
    }

    private function postAttempt(string $url, array $data): TestResponse
    {
        return $this->post($url, $data + ['attempt_token' => $this->attemptTokenFor($url)]);
    }

    private function attemptTokenFor(string $url): string
    {
        $response = $this->get($url, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(MemberInertia::class)->version(request()),
        ])->assertOk();
        $token = $response->json('props.attemptToken');
        $this->assertIsString($token);

        return $token;
    }

    private function training(string $title, User $member): array
    {
        $batch = TrainingBatch::create(['title' => $title, 'scheduled_on' => today()]);
        $assignment = $batch->assignments()->create([
            'sme_id' => $this->user(TrainingRole::Sme)->id,
            'member_id' => $member->id,
        ]);

        return [$batch, $assignment];
    }

    private function user(TrainingRole $role): User
    {
        $user = User::factory()->make();
        $user->role = $role;
        $user->save();

        return $user;
    }
}
