<?php

namespace App\Observers;

use App\Models\Department;
use App\Models\Position;
use App\Models\SmeTrainingSession;
use App\Models\Team;
use App\Models\TrainingAssignment;
use App\Models\TrainingAttempt;
use App\Models\TrainingAuditEntry;
use App\Models\TrainingBatch;
use App\Models\TrainingCategory;
use App\Models\TrainingMaterial;
use App\Models\TrainingModule;
use App\Models\TrainingQuestion;
use App\Models\TrainingTransitionRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class TrainingAuditObserver
{
    public const FIELDS = [
        User::class => ['name', 'email', 'role', 'employee_number', 'department_id', 'team_id', 'manager_id', 'position_id', 'deactivated_at'],
        Department::class => ['name'],
        Position::class => ['name', 'department_id', 'reports_to_id'],
        Team::class => ['name', 'department_id'],
        TrainingCategory::class => ['name'],
        TrainingBatch::class => ['title', 'scheduled_on', 'post_test_due_on', 'description', 'training_category_id', 'trainer', 'location', 'post_test_by_module', 'archived_at', 'pass_score', 'requires_attendance'],
        TrainingAssignment::class => ['training_batch_id', 'sme_id', 'member_id', 'deleted_at', 'post_test_extended_until', 'post_test_extension_reason', 'extra_attempts', 'module_extra_attempts', 'extra_attempt_reason'],
        SmeTrainingSession::class => ['training_batch_id', 'sme_id', 'previous_session_id', 'number', 'scheduled_on', 'status', 'reason', 'recorded_by_id', 'recorded_at'],
        TrainingModule::class => ['training_batch_id', 'title', 'position', 'authored_by_id'],
        TrainingMaterial::class => ['training_batch_id', 'training_module_id', 'version', 'title', 'status', 'submitted_by_id', 'reviewed_by_id', 'review_note'],
        TrainingQuestion::class => ['training_batch_id', 'training_module_id', 'prompt', 'position', 'authored_by_id'],
        TrainingAttempt::class => ['training_assignment_id', 'training_module_id', 'number', 'score'],
        TrainingTransitionRecord::class => ['training_assignment_id', 'attendance', 'score', 'imported_by_id'],
    ];

    public function created(Model $record): void
    {
        $this->record($record, 'created', null, Arr::only($record->getAttributes(), self::FIELDS[$record::class]));
    }

    public function updated(Model $record): void
    {
        $after = Arr::only($record->getChanges(), self::FIELDS[$record::class]);

        if ($after !== []) {
            $this->record($record, 'updated', Arr::only($record->getRawOriginal(), array_keys($after)), $after);

        }

        if ($record instanceof User && $record->wasChanged('password')) {
            $this->record($record, 'password_changed');
        } elseif ($record instanceof TrainingQuestion && $record->wasChanged(['choices', 'correct_index'])) {
            $this->record($record, 'answer_changed');
        }
    }

    public function deleted(Model $record): void
    {
        $this->record($record, 'removed', Arr::only($record->getRawOriginal(), self::FIELDS[$record::class]));
    }

    private function record(Model $record, string $operation, ?array $before = null, ?array $after = null): void
    {
        TrainingAuditEntry::create([
            'actor_id' => auth()->id(),
            'ip_address' => request()?->ip(),
            'subject_type' => class_basename($record),
            'subject_id' => $record->getKey(),
            'operation' => $operation,
            'before' => $before,
            'after' => $after,
        ]);
    }
}
