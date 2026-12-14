<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'scheduled_on', 'description'])]
class TrainingBatch extends Model
{
    protected function casts(): array
    {
        return ['scheduled_on' => 'date'];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TrainingAssignment::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(TrainingMaterial::class)->orderBy('position');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(TrainingQuestion::class)->orderBy('position');
    }

    public function syncAssignments(array $assignments): void
    {
        $this->assignments()->whereNotIn('member_id', array_column($assignments, 'member_id'))->delete();

        foreach ($assignments as $assignment) {
            $record = $this->assignments()->withTrashed()->firstOrNew(['member_id' => $assignment['member_id']]);
            $record->sme_id = $assignment['sme_id'];
            $record->deleted_at = null;
            $record->save();
        }
    }
}
