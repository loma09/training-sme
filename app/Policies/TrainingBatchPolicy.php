<?php

namespace App\Policies;

use App\Enums\TrainingRole;
use App\Models\SmeTrainingSession;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use App\Models\TrainingModule;
use App\Models\TrainingQuestion;
use App\Models\User;

class TrainingBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [TrainingRole::SuperAdmin, TrainingRole::HrAdmin, TrainingRole::Sme], true);
    }

    public function viewResults(User $user, TrainingBatch $batch): bool
    {
        return in_array($user->role, [TrainingRole::SuperAdmin, TrainingRole::HrAdmin], true);
    }

    public function create(User $user): bool
    {
        return $user->role === TrainingRole::HrAdmin;
    }

    public function update(User $user, TrainingBatch $batch): bool
    {
        return $user->role === TrainingRole::HrAdmin;
    }

    public function viewSmeAttendance(User $user, TrainingBatch $batch): bool
    {
        return $this->viewResults($user, $batch) || $this->isAssignedSme($user, $batch);
    }

    public function viewMaterials(User $user, TrainingBatch $batch): bool
    {
        return $this->viewResults($user, $batch) || $this->isAssignedSme($user, $batch);
    }

    public function viewQuestions(User $user, TrainingBatch $batch): bool
    {
        return $this->viewMaterials($user, $batch)
            && ! $batch->assignments()->where('member_id', $user->id)->exists();
    }

    public function submitMaterials(User $user, TrainingBatch $batch): bool
    {
        return $this->isAssignedSme($user, $batch)
            && $batch->smeSessions()->where('sme_id', $user->id)->where('status', SmeTrainingSession::ATTENDED)->exists();
    }

    public function editModule(User $user, TrainingBatch $batch, TrainingModule $module): bool
    {
        return (int) $module->training_batch_id === (int) $batch->id
            && $this->submitMaterials($user, $batch)
            && $this->ownsContent($user, $batch, $module->authored_by_id);
    }

    public function createQuestion(User $user, TrainingBatch $batch, ?TrainingModule $module): bool
    {
        return $module === null
            ? ! $batch->post_test_by_module && $this->submitMaterials($user, $batch)
            : $batch->post_test_by_module && $this->editModule($user, $batch, $module);
    }

    public function editQuestion(User $user, TrainingBatch $batch, TrainingQuestion $question): bool
    {
        return (int) $question->training_batch_id === (int) $batch->id
            && $this->ownsContent($user, $batch, $question->authored_by_id)
            && $this->createQuestion($user, $batch, $question->trainingModule);
    }

    private function ownsContent(User $user, TrainingBatch $batch, ?int $authorId): bool
    {
        return (int) $authorId === (int) $user->id
            || ($authorId === null && ! $batch->assignments()->where('sme_id', '!=', $user->id)->exists());
    }

    private function isAssignedSme(User $user, TrainingBatch $batch): bool
    {
        return $user->role === TrainingRole::Sme
            && $batch->assignments()->where('sme_id', $user->id)->exists();
    }

    public function reviseMaterial(User $user, TrainingBatch $batch, TrainingMaterial $material): bool
    {
        return $material->training_batch_id === $batch->id
            && $this->submitMaterials($user, $batch)
            && ($material->submitted_by_id === $user->id
                || ($material->submitted_by_id === null && ! $batch->assignments()->where('sme_id', '!=', $user->id)->exists()));
    }

    public function previewMaterial(User $user, TrainingBatch $batch, TrainingMaterial $material): bool
    {
        return $material->training_batch_id === $batch->id && $this->viewMaterials($user, $batch)
            && ($this->viewResults($user, $batch)
                || $material->status === TrainingMaterial::APPROVED
                || $material->submitted_by_id === $user->id);
    }

    public function reviewMaterial(User $user, TrainingBatch $batch, TrainingMaterial $material): bool
    {
        return $user->role === TrainingRole::HrAdmin
            && $material->training_batch_id === $batch->id
            && $material->status === TrainingMaterial::PENDING;
    }
}
