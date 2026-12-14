<?php

namespace Tests\Feature;

use App\Enums\TrainingRole;
use App\Http\Middleware\MemberInertia;
use App\Models\TrainingBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MemberTrainingTest extends TestCase
{
    use RefreshDatabase;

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
