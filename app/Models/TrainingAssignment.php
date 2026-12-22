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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
        if ($batch->post_test_by_module) {
            $modules = $this->moduleResults($batch);
            $status = match (true) {
                $modules->isNotEmpty() && $modules->every(fn (array $module): bool => $module['status'] === 'passed') => 'passed',
                $modules->contains(fn (array $module): bool => $module['attempts'] > 0) => 'failed',
                default => 'untaken',
            };
        } else {
            $status = TrainingAttempt::statusForScore($this->latestAttempt?->score, $batch->pass_score);
        }

        return $status !== 'passed' && $this->postTestDeadlinePassed($batch) ? 'overdue' : $status;
    }

    public function moduleResults(TrainingBatch $batch): Collection
    {
        $attempts = $this->moduleAttempts->groupBy('training_module_id');

        return $batch->modules->keyBy('id')->map(function (TrainingModule $module) use ($attempts, $batch): array {
            $history = $attempts->get($module->id, collect());
            $score = $history->first()?->score;

            return [
                'name' => $module->title,
                'score' => $score,
                'attempts' => $history->count(),
                'status' => TrainingAttempt::statusForScore($score, $batch->pass_score),
            ];
        });
    }

    public function canExtendPostTest(TrainingBatch $batch): bool
    {
        if ($batch->post_test_due_on === null) {
            return false;
        }

        if ($batch->post_test_by_module) {
            return $this->moduleResults($batch)->contains(fn (array $module): bool => $module['status'] !== 'passed'
                && $module['attempts'] < TrainingAttempt::ATTEMPT_LIMIT);
        }

        $latest = $this->latestAttempt;

        return $latest === null || ($latest->score < $batch->pass_score && $latest->number < TrainingAttempt::ATTEMPT_LIMIT);
    }

    /** One initial attendance per batch. Each subsequent failure requires a new attendance tied to that failed submission. */
    public function briefingRequirement(TrainingBatch $batch): ?array
    {
        if (! $batch->requires_attendance || $this->postTestStatus($batch) === 'passed') {
            return null;
        }
        $latest = $batch->post_test_by_module ? $this->moduleAttempts->first() : $this->latestAttempt;
        if ($latest && $latest->score >= $batch->pass_score) {
            return null;
        }
        $count = $batch->post_test_by_module ? $this->moduleAttempts->where('training_module_id', $latest?->training_module_id)->count() : ($latest?->number ?? 0);
        if ($count >= TrainingAttempt::ATTEMPT_LIMIT) {
            return null;
        }
        $records = DB::table('briefing_members as m')->join('briefings as b', 'b.id', '=', 'm.briefing_id')
            ->where('m.training_assignment_id', $this->id)->where('m.after_attempt_id', $latest?->id)->whereNull('b.cancelled_at')
            ->orderByDesc('b.id')->get(['b.sme_id', 'b.starts_at', 'b.ends_at', 'b.location', 'm.attendance']);
        if ($records->contains('attendance', 'present')) {
            return null;
        }
        $scheduled = $records->first(fn (object $row): bool => $row->sme_id == $this->sme_id && ! $row->attendance && $row->ends_at > now(TrainingBatch::POST_TEST_TIMEZONE)->toDateTimeString());

        return ['after' => $latest?->id, 'label' => $latest ? 'Sosialisasi ulang sebelum percobaan '.($count + 1) : 'Sosialisasi awal',
            'schedule' => $scheduled ? substr($scheduled->starts_at, 0, 16).' WIB · '.$scheduled->location : null];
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
                ->whereNot(fn (Builder $assignment) => $assignment->withPassedPostTest());

            return;
        }

        if (in_array($status, ['failed', 'untaken'], true)) {
            $query->whereNot(fn (Builder $assignment) => $assignment->withExpiredPostTestDeadline());
        }

        match ($status) {
            'passed' => $query->withPassedPostTest(),
            'failed' => $query->whereHas('attempts')->whereNot(fn (Builder $assignment) => $assignment->withPassedPostTest()),
            'untaken' => $query->whereDoesntHave('attempts'),
            default => null,
        };
    }

    #[Scope]
    protected function withPassedPostTest(Builder $query): void
    {
        $query->where(function (Builder $assignment): void {
            $assignment
                ->where(fn (Builder $legacy) => $legacy
                    ->whereHas('trainingBatch', fn (Builder $batch) => $batch->where('post_test_by_module', false))
                    ->whereHas('latestAttempt', fn (Builder $attempt) => $attempt->whereColumn('training_attempts.score', '>=', 'training_attempts.pass_score')))
                ->orWhereHas('trainingBatch', fn (Builder $batch) => $batch
                    ->where('post_test_by_module', true)
                    ->whereHas('modules')
                    ->whereDoesntHave('modules', fn (Builder $module) => $module->whereNotExists(
                        TrainingAttempt::query()->selectRaw('1')
                            ->whereColumn('training_attempts.training_assignment_id', 'training_assignments.id')
                            ->whereColumn('training_attempts.training_module_id', 'training_modules.id')
                            ->whereColumn('training_attempts.score', '>=', 'training_attempts.pass_score')->toBase(),
                    )));
        });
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
        return $this->hasOne(TrainingAttempt::class)->ofMany(['number' => 'max'],
            fn (Builder $attempt) => $attempt->whereNull('training_module_id'));
    }

    public function moduleAttempts(): HasMany
    {
        return $this->attempts()->whereNotNull('training_module_id')->latest('number');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TrainingAttempt::class);
    }
}
