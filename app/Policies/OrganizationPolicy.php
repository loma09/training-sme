<?php

namespace App\Policies;

use App\Enums\TrainingRole;
use App\Models\Department;
use App\Models\Position;
use App\Models\Team;
use App\Models\TrainingBatch;
use App\Models\TrainingCategory;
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

    public function delete(User $user, Model $record): bool
    {
        return $this->viewAny($user) && match (true) {
            $record instanceof Department => ! $record->employees()->exists()
                && ! $record->positions()->exists() && ! $record->teams()->exists(),
            $record instanceof Position => ! ($record->employees_count ?? $record->employees()->count())
                && ! ($record->subordinate_positions_exists ?? $record->subordinatePositions()->exists()),
            $record instanceof Team => ! User::query()->where('team_id', $record->id)->exists(),
            $record instanceof TrainingCategory => ! TrainingBatch::query()->where('training_category_id', $record->id)->exists(),
            default => false,
        };
    }
}
