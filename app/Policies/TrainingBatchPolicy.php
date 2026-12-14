<?php

namespace App\Policies;

use App\Enums\TrainingRole;
use App\Models\TrainingBatch;
use App\Models\User;

class TrainingBatchPolicy
{
    public function viewAny(User $user): bool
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
}
