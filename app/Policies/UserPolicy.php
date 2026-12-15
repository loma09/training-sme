<?php

namespace App\Policies;

use App\Enums\TrainingRole;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [TrainingRole::HrAdmin, TrainingRole::SuperAdmin], true);
    }

    public function create(User $user): bool
    {
        return $user->role === TrainingRole::SuperAdmin;
    }

    public function update(User $user, User $employee): bool
    {
        return $user->role === TrainingRole::SuperAdmin;
    }

    public function assignRole(User $user, TrainingRole $role): bool
    {
        return $user->role === TrainingRole::SuperAdmin;
    }
}
