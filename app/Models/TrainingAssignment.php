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
use Illuminate\Validation\ValidationException;

#[Fillable(['sme_id', 'member_id'])]
class TrainingAssignment extends Model
{
    use SoftDeletes;

    protected $attributes = ['extra_attempts' => 0];

    protected function casts(): array
    {
        return [
            'post_test_extended_until' => 'immutable_date',
            'extra_attempts' => 'integer',
            'module_extra_attempts' => 'array',
        ];
    }

    public function attemptLimit(?int $moduleId = null): int
    {
        $extra = $moduleId === null ? $this->extra_attempts : ($this->module_extra_attempts[$moduleId] ?? 0);

        return TrainingAttempt::ATTEMPT_LIMIT + max(0, (int) $extra);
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
        if (! $batch->post_test_due_on || $this->postTestStatus($batch) === 'passed') {
            return false;
        }

        return ! $this->attemptsExhausted($batch) || $this->extra_attempts < 10;
    }

    public function pendingModuleId(TrainingBatch $batch): ?int
    {
        if (! $batch->post_test_by_module) {
            return null;
        }
        $id = $this->moduleResults($batch)->search(fn (array $result): bool => $result['status'] !== 'passed');

        return $id === false ? null : $id;
    }

    public function attemptsExhausted(TrainingBatch $batch): bool
    {
        if ($batch->post_test_by_module) {
            $id = $this->pendingModuleId($batch);

            return $id !== null && $this->moduleAttempts->where('training_module_id', $id)->count() >= $this->attemptLimit($id);
        }

        return $this->latestAttempt && $this->latestAttempt->score < $batch->pass_score
            && $this->latestAttempt->number >= $this->attemptLimit();
    }

    public function canGrantExtraAttempt(TrainingBatch $batch): bool
    {
        return $this->extra_attempts < 10 && ! $this->postTestDeadlinePassed($batch) && $this->attemptsExhausted($batch);
    }

    public function grantExtraAttempt(TrainingBatch $batch, string $reason): void
    {
        if (! $this->canGrantExtraAttempt($batch)) {
            throw ValidationException::withMessages(['extra_attempt_reason' => 'Periksa tenggat dan sisa kesempatan tes peserta.']);
        }
        $id = $this->pendingModuleId($batch);
        if ($id !== null) {
            $extra = $this->module_extra_attempts ?? [];
            $extra[$id] = ($extra[$id] ?? 0) + 1;
            $this->module_extra_attempts = $extra;
        }
        $this->extra_attempts++;
        $this->extra_attempt_reason = trim($reason);
        $this->save();
    }

    /** @param list<int> $assignmentIds */
    public static function briefingRecords(array $assignmentIds): Collection
    {
        return DB::table('briefing_members as m')->join('briefings as b', 'b.id', '=', 'm.briefing_id')
            ->whereIn('m.training_assignment_id', $assignmentIds)->whereNull('b.cancelled_at')
            ->orderByDesc('b.id')->get(['m.training_assignment_id', 'm.after_attempt_id', 'b.sme_id', 'b.starts_at', 'b.ends_at', 'b.location', 'm.attendance'])
            ->groupBy('training_assignment_id');
    }

    /** One initial attendance per batch. Each subsequent failure requires a new attendance tied to that failed submission. */
    public function briefingRequirement(TrainingBatch $batch, ?Collection $records = null): ?array
    {
        if (! $batch->requires_attendance || $this->postTestStatus($batch) === 'passed') {
            return null;
        }
        $latest = $batch->post_test_by_module ? $this->moduleAttempts->first() : $this->latestAttempt;
        if ($latest && $latest->score >= $batch->pass_score) {
            return null;
        }
        $count = $batch->post_test_by_module ? $this->moduleAttempts->where('training_module_id', $latest?->training_module_id)->count() : ($latest?->number ?? 0);
        if ($count >= $this->attemptLimit($latest?->training_module_id)) {
            return null;
        }
        $records ??= self::briefingRecords([$this->id])->get($this->id, collect());
        $records = $records->where('after_attempt_id', $latest?->id);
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
