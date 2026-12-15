<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['sme_id', 'member_id'])]
class TrainingAssignment extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['post_test_extended_until' => 'immutable_date'];
    }

    public function trainingBatch(): BelongsTo
    {
        return $this->belongsTo(TrainingBatch::class);
    }

    public function postTestDueOn(TrainingBatch $batch): ?CarbonImmutable
    {
        $batchDate = $batch->post_test_due_on;
        $extension = $this->post_test_extended_until;

        return $batchDate !== null && $extension?->greaterThan($batchDate) ? $extension : $batchDate;
    }

    public function postTestDeadlinePassed(TrainingBatch $batch): bool
    {
        $date = $this->postTestDueOn($batch);

        return $date !== null && $date->toDateString() < today(TrainingBatch::POST_TEST_TIMEZONE)->toDateString();
    }

    public function postTestStatus(TrainingBatch $batch): string
    {
        $status = TrainingAttempt::statusForScore($this->latestAttempt?->score);

        return $status !== 'passed' && $this->postTestDeadlinePassed($batch) ? 'overdue' : $status;
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function sme(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sme_id');
    }

    #[Scope]
    protected function withTestStatus(Builder $query, ?string $status): void
    {
        if ($status === 'overdue') {
            $query->withExpiredPostTestDeadline()
                ->whereDoesntHave('latestAttempt', fn (Builder $attempt) => $attempt->where('score', '>=', TrainingAttempt::PASS_SCORE));

            return;
        }

        if (in_array($status, ['failed', 'untaken'], true)) {
            $query->whereNot(fn (Builder $assignment) => $assignment->withExpiredPostTestDeadline());
        }

        match ($status) {
            'passed' => $query->whereHas('latestAttempt', fn (Builder $attempt) => $attempt->where('score', '>=', TrainingAttempt::PASS_SCORE)),
            'failed' => $query->whereHas('latestAttempt', fn (Builder $attempt) => $attempt->where('score', '<', TrainingAttempt::PASS_SCORE)),
            'untaken' => $query->whereDoesntHave('attempts'),
            default => null,
        };
    }

    #[Scope]
    protected function withExpiredPostTestDeadline(Builder $query): void
    {
        $today = today(TrainingBatch::POST_TEST_TIMEZONE)->toDateString();
        $query->whereHas('trainingBatch', fn (Builder $batch) => $batch->where('post_test_due_on', '<', $today))
            ->where(fn (Builder $assignment) => $assignment->whereNull('post_test_extended_until')
                ->orWhere('post_test_extended_until', '<', $today));
    }

    public function transitionRecord(): HasOne
    {
        return $this->hasOne(TrainingTransitionRecord::class);
    }

    public function latestAttempt(): HasOne
    {
        return $this->hasOne(TrainingAttempt::class)->ofMany('number', 'max');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TrainingAttempt::class);
    }
}
