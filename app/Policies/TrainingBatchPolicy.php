<?php

namespace App\Policies;

use App\Enums\TrainingRole;
use App\Models\SmeTrainingSession;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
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

    public function submitMaterials(User $user, TrainingBatch $batch): bool
    {
        return $this->isAssignedSme($user, $batch)
            && $batch->smeSessions()->where('sme_id', $user->id)->where('status', SmeTrainingSession::ATTENDED)->exists();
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
