<?php

namespace App\Policies;

use App\Enums\TrainingRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class OrganizationPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [TrainingRole::HrAdmin, TrainingRole::SuperAdmin], true);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }
}
