<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['sme_id', 'previous_session_id', 'number', 'scheduled_on', 'status', 'reason', 'recorded_by_id', 'recorded_at'])]
class SmeTrainingSession extends Model
{
    public const SCHEDULED = 'scheduled';

    public const ATTENDED = 'attended';

    public const ABSENT = 'absent';

    public function trainingBatch(): BelongsTo
    {
        return $this->belongsTo(TrainingBatch::class);
    }

    public function sme(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sme_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }

    public function nextSession(): HasOne
    {
        return $this->hasOne(self::class, 'previous_session_id');
    }

    protected function casts(): array
    {
        return ['scheduled_on' => 'date', 'recorded_at' => 'datetime'];
    }
}
