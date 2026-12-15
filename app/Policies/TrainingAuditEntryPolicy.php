<?php

namespace App\Policies;

use App\Enums\TrainingRole;
use App\Models\User;

class TrainingAuditEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [TrainingRole::HrAdmin, TrainingRole::SuperAdmin], true);
    }
}
