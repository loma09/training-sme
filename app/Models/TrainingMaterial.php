<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'title', 'training_module_id', 'pdf_path', 'source_path', 'position', 'status', 'submitted_by_id',
    'submission_token', 'reviewed_by_id', 'reviewed_at', 'review_note', 'version', 'submitted_at',
])]
class TrainingMaterial extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public function trainingModule(): BelongsTo
    {
        return $this->belongsTo(TrainingModule::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TrainingMaterialVersion::class)->orderByDesc('version');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_id');
    }
}
