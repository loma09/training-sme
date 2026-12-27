<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'title', 'training_module_id', 'pdf_path', 'source_path', 'position', 'status', 'submitted_by_id',
    'submission_token', 'reviewed_by_id', 'reviewed_at', 'review_note', 'version', 'submitted_at',
])]
class TrainingMaterial extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public function trainingBatch(): BelongsTo
    {
        return $this->belongsTo(TrainingBatch::class);
    }

    public function trainingModule(): BelongsTo
    {
        return $this->belongsTo(TrainingModule::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TrainingMaterialVersion::class)->orderByDesc('version');
    }

    public function publishedVersion(): HasOne
    {
        return $this->hasOne(TrainingMaterialVersion::class)->ofMany(['version' => 'max'],
            fn (Builder $query) => $query->where('status', self::APPROVED));
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where(fn (Builder $material) => $material->where('status', self::APPROVED)->orWhereHas('publishedVersion'));
    }

    public function forParticipant(): self
    {
        if ($this->status === self::APPROVED) {
            return $this;
        }

        $file = clone $this;
        $file->fill($this->publishedVersion->only('title', 'version', 'pdf_path', 'source_path'));

        return $file;
    }

    public function reads(): BelongsToMany
    {
        return $this->belongsToMany(TrainingAssignment::class, 'training_material_reads')->withTrashed();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_id');
    }
}
