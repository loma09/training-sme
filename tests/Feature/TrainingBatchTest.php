<?php

namespace Tests\Feature;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource\Pages\CreateTrainingBatch;
use App\Filament\Resources\TrainingBatchResource\Pages\EditTrainingBatch;
use App\Models\TrainingBatch;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private function usePanel(TrainingRole $role): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->user($role));
    }

    private function user(TrainingRole $role): User
    {
        $user = User::factory()->make();
        $user->role = $role;
        $user->save();

        return $user;
    }
}
