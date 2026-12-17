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
        $batch->materials()->create([
            'training_module_id' => $first->id, 'title' => 'Materi orientasi',
            'pdf_path' => 'training/intro.pdf', 'position' => 1,
        ]);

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
        $this->get($firstUrl, $headers)->assertJsonCount(1, 'props.questions')
            ->assertJsonPath('props.moduleTitle', 'Orientasi');
        $this->get($secondUrl, $headers)->assertJsonCount(0, 'props.questions');
        $this->post($secondUrl, ['answers' => [$questions[$second->id]->id => 0]])->assertSessionHasErrors('answers');

        $this->post($firstUrl, ['answers' => [$questions[$second->id]->id => 0]])->assertSessionHasErrors('answers');
        $this->post($firstUrl, ['answers' => [$questions[$first->id]->id => 1]])->assertRedirect($firstUrl);
        $this->post($firstUrl, ['answers' => [$questions[$first->id]->id => 0]])->assertRedirect($firstUrl);
        $this->post($firstUrl, ['answers' => [$questions[$first->id]->id => 0]])->assertConflict();
        $this->get($url, $headers)->assertJsonPath('props.moduleProgress.passed', 1)
            ->assertJsonPath('props.moduleProgress.total', 2)
            ->assertJsonPath('props.modules.0.testHref', route('member.module.test', [$batch, $first]));
        $this->get('/member?status=failed', $headers)->assertJsonPath('props.trainings.0.id', $batch->id);
        $this->get('/member?status=passed', $headers)->assertJsonCount(0, 'props.trainings');

        $batch->materials()->create([
            'training_module_id' => $second->id, 'title' => 'Materi prosedur',
            'pdf_path' => 'training/procedure.pdf', 'position' => 2,
        ]);
        $this->get($secondUrl, $headers)->assertJsonPath('props.remaining', 3);
        $this->post($secondUrl, ['answers' => [$questions[$second->id]->id => 0]])->assertRedirect($secondUrl);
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
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('training_module_id', $exception->errors());
        }

        $otherAssignment->attempts()->create(['number' => 1, 'score' => 70, 'answers' => []]);
        $otherAssignment->delete();
        try {
            $other->enableModulePostTests($foreign->id);
            $this->fail('Riwayat peserta yang dihapus tetap harus melindungi format tes lama.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('training_module_id', $exception->errors());
        }

        $batch->enableModulePostTests($target->id);
        $this->assertTrue($batch->post_test_by_module);
        $this->assertSame($target->id, $question->fresh()->training_module_id);
        $this->assertFalse($other->fresh()->post_test_by_module);
        $this->assertDatabaseCount('training_attempts', 1);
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
        $this->actingAs($member)->get("$url/tes", $headers)->assertOk()
            ->assertJsonPath('props.deadlinePassed', false)
            ->assertJsonCount(1, 'props.questions');

        $this->travelTo(Carbon::parse('2027-01-20 17:00:00', 'UTC'));
        $this->get("$url/tes", $headers)->assertOk()
            ->assertJsonPath('props.deadlinePassed', true)
            ->assertJsonCount(0, 'props.questions');
        $this->post("$url/tes", ['answers' => [$question->id => 0]])->assertSessionHasErrors('answers');
        $this->assertDatabaseCount('training_attempts', 1);
        $this->get("$url/materi/{$file->id}/pdf")->assertOk();
        $this->get('/member?status=overdue', $headers)->assertJsonPath('props.trainings.0.status', 'overdue');
        $this->get('/member?status=failed', $headers)->assertJsonCount(0, 'props.trainings');

        $assignment->forceFill(['post_test_extended_until' => '2027-01-21'])->save();
        $this->get('/member?status=overdue', $headers)->assertJsonCount(0, 'props.trainings');
        $this->get("$url/tes", $headers)->assertJsonPath('props.deadlinePassed', false)
            ->assertJsonPath('props.postTestDue', '21 Januari 2027');
        $this->post("$url/tes", ['answers' => [$question->id => 0]])->assertRedirect("$url/tes");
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

        $this->post($url, ['answers' => [$questions[0] => 0]])->assertSessionHasErrors('answers');
        $this->assertDatabaseCount('training_attempts', 0);
        $this->post($url, ['answers' => $fail])->assertRedirect($url);
        $this->post($url, ['answers' => $pass])->assertRedirect($url);
        $this->post($url, ['answers' => $pass])->assertStatus(409);
        $this->assertDatabaseHas('training_attempts', ['training_assignment_id' => $assignment->id, 'number' => 2, 'score' => 70]);

        [$other, $otherAssignment] = $this->training('Training B', $member);
        $question = $other->questions()->create(['prompt' => 'Tes ulang', 'choices' => ['A', 'B'], 'correct_index' => 0, 'position' => 1]);
        $otherUrl = "/member/training/{$other->id}/tes";

        for ($i = 0; $i < 3; $i++) {
            $this->post($otherUrl, ['answers' => [$question->id => 1]])->assertRedirect($otherUrl);
        }
        $this->post($otherUrl, ['answers' => [$question->id => 0]])->assertStatus(409);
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
        ])->assertSessionHasErrors('quiz_revision');
        $this->assertDatabaseCount('training_attempts', 0);

        $this->post($url, [
            'answers' => [$question->id => 1],
            'quiz_revision' => $this->get($url, $headers)->json('props.quizRevision'),
        ])->assertRedirect($url);
        $this->assertDatabaseHas('training_attempts', ['training_assignment_id' => $assignment->id, 'score' => 100]);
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
