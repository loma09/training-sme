<?php

namespace App\Policies;

use App\Enums\TrainingRole;
use App\Models\SmeTrainingSession;
use App\Models\TrainingAssignment;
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

    public function delete(User $user, User $employee): bool
    {
        return $this->update($user, $employee) && ! $user->is($employee)
            && $employee->email === null && $employee->password === null
            && in_array($employee->role, [null, TrainingRole::Member], true)
            && ! User::query()->where('manager_id', $employee->id)->exists()
            && ! TrainingAssignment::withTrashed()->where('member_id', $employee->id)->orWhere('sme_id', $employee->id)->exists()
            && ! SmeTrainingSession::query()->where('sme_id', $employee->id)->exists();
    }

    public function assignRole(User $user, TrainingRole $role): bool
    {
        return $user->role === TrainingRole::SuperAdmin;
    }
}
