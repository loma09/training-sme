<?php

namespace App\Models;

use App\Enums\TrainingRole;
use App\Notifications\TrainingAssignedNotification;
use App\Services\TrainingFollowUp;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

#[Fillable(['title', 'scheduled_on', 'post_test_due_on', 'description', 'training_category_id', 'trainer', 'location', 'post_test_by_module', 'pass_score', 'requires_attendance'])]
class TrainingBatch extends Model
{
    public const POST_TEST_TIMEZONE = 'Asia/Jakarta';

    protected $attributes = ['post_test_by_module' => false, 'pass_score' => 70, 'requires_attendance' => false];

    protected function casts(): array
    {
        return [
            'scheduled_on' => 'date',
            'post_test_due_on' => 'immutable_date',
            'post_test_by_module' => 'boolean',
            'pass_score' => 'integer',
            'requires_attendance' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function isUpcoming(): bool
    {
        return $this->scheduled_on->toDateString() > today(self::POST_TEST_TIMEZONE)->toDateString();
    }

    public function trainingCategory(): BelongsTo
    {
        return $this->belongsTo(TrainingCategory::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TrainingAssignment::class);
    }

    public function smeSessions(): HasMany
    {
        return $this->hasMany(SmeTrainingSession::class);
    }

    public function modules(): HasMany
    {
        return $this->hasMany(TrainingModule::class)->orderBy('position')->orderBy('id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(TrainingMaterial::class)->orderBy('position');
    }

    public function approvedMaterials(): HasMany
    {
        return $this->materials()->published();
    }

    public function questions(): HasMany
    {
        return $this->hasMany(TrainingQuestion::class)->orderBy('position');
    }

    public function cancelUpcomingBriefings(): void
    {
        $sessions = DB::table('briefings')->where('training_batch_id', $this->id)
            ->whereNull('cancelled_at')->where('ends_at', '>', now(self::POST_TEST_TIMEZONE))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('briefing_members')
                ->whereColumn('briefing_id', 'briefings.id')->whereNotNull('attendance'))
            ->lockForUpdate()->pluck('id');
        if ($sessions->isEmpty()) {
            return;
        }
        DB::table('briefings')->whereIn('id', $sessions)->update(['cancelled_at' => now(), 'updated_at' => now()]);
        foreach ($sessions as $id) {
            TrainingFollowUp::audit('Briefing', $id, 'cancelled', ['reason' => 'Batch diarsipkan']);
        }

        DB::afterCommit(function () use ($sessions) {
            $invited = DB::table('briefing_members')->whereIn('briefing_id', $sessions)->select('training_assignment_id');
            foreach ($this->assignments()->whereIn('id', $invited)->with('member')->lazyById(100) as $assignment) {
                TrainingFollowUp::notice($assignment->member, 'Sosialisasi dibatalkan',
                    $this->title.' telah diarsipkan. Jadwal sosialisasi dibatalkan.', route('member.index', absolute: false));
            }
        });
    }

    public function canDeleteDraft(): bool
    {
        return $this->archived_at === null
            && ! DB::table('briefings')->where('training_batch_id', $this->id)->exists()
            && ! $this->modules()->exists()
            && ! $this->materials()->exists()
            && ! $this->questions()->exists()
            && ! $this->smeSessions()->where(fn ($query) => $query
                ->where('status', '!=', SmeTrainingSession::SCHEDULED)
                ->orWhereNotNull('recorded_at')->orWhereNotNull('previous_session_id'))->exists()
            && ! $this->assignments()->withTrashed()->where(fn ($query) => $query
                ->whereNotNull('deleted_at')->orWhereNotNull('post_test_extended_until')
                ->orWhereHas('attempts')->orWhereHas('transitionRecord'))->exists();
    }

    public function enableModulePostTests(?int $moduleId): void
    {
        DB::transaction(function () use ($moduleId): void {
            $batch = self::query()->lockForUpdate()->findOrFail($this->getKey());
            if ($batch->post_test_by_module) {
                return;
            }

            if ($batch->assignments()->withTrashed()->whereHas('attempts')->exists()) {
                throw ValidationException::withMessages([
                    'training_module_id' => 'Batch sudah memiliki hasil post-test. Buat batch baru untuk memakai tes per modul.',
                ]);
            }

            if (! $batch->modules()->exists()) {
                throw ValidationException::withMessages(['training_module_id' => 'Tambahkan setidaknya satu modul terlebih dahulu.']);
            }

            $questions = $batch->questions()->whereNull('training_module_id');
            $module = $moduleId === null ? null : $batch->modules()->find($moduleId);
            if (($moduleId !== null || $questions->exists()) && $module === null) {
                throw ValidationException::withMessages(['training_module_id' => 'Pilih modul tujuan untuk soal lama.']);
            }

            if ($module !== null) {
                $questions->reorder()->eachById(fn (TrainingQuestion $question) => $question->update(['training_module_id' => $module->id]));
            }

            $batch->update(['post_test_by_module' => true]);
        }, attempts: 3);

        $this->refresh();
    }

    public function syncAssignments(array $assignments): void
    {
        if (array_intersect(array_column($assignments, 'sme_id'), array_column($assignments, 'member_id')) !== []) {
            throw ValidationException::withMessages([
                'data.assignments' => 'SME pendamping tidak bisa menjadi peserta di batch yang sama.',
            ]);
        }

        $employeeIds = array_merge(array_column($assignments, 'sme_id'), array_column($assignments, 'member_id'));
        if (User::query()->whereIn('id', $employeeIds)
            ->where(fn ($query) => $query->whereNull('email')->orWhereNull('password'))->exists()) {
            throw ValidationException::withMessages([
                'data.assignments' => 'Peserta dan SME pendamping harus memiliki akun login.',
            ]);
        }

        $currentAssignments = $this->assignments()->pluck('sme_id', 'member_id');
        $existingSmeIds = $currentAssignments->unique()->values()->all();
        $inactive = User::query()->whereIn('id', $employeeIds)->whereNotNull('deactivated_at')->pluck('id')->flip();
        $replacements = collect($assignments)->keyBy('member_id');
        foreach ($assignments as $assignment) {
            $memberId = (int) $assignment['member_id'];
            $smeId = (int) $assignment['sme_id'];
            if ((int) $currentAssignments->get($memberId) !== $smeId && ($inactive->has($memberId) || $inactive->has($smeId))) {
                throw ValidationException::withMessages(['data.assignments' => 'Pilih peserta dan SME yang aktif untuk penugasan baru atau perubahan pendamping.']);
            }
        }

        $nextSmeIds = $replacements->pluck('sme_id')->map(fn ($id): int => (int) $id)->unique();
        foreach ($existingSmeIds as $oldSmeId) {
            if ($nextSmeIds->contains((int) $oldSmeId)) {
                continue;
            }

            $successors = $currentAssignments->filter(fn ($smeId): bool => (int) $smeId === (int) $oldSmeId)
                ->keys()->map(fn ($id) => $replacements->get($id)['sme_id'] ?? null)->filter()
                ->map(fn ($id): int => (int) $id)->unique();

            if ($successors->count() === 1) {
                $this->transferContent((int) $oldSmeId, $successors->first());
            } elseif ($this->modules()->where('authored_by_id', $oldSmeId)->exists()
                || $this->questions()->where('authored_by_id', $oldSmeId)->exists()
                || $this->materials()->where('submitted_by_id', $oldSmeId)->exists()) {
                throw ValidationException::withMessages(['data.assignments' => 'Pilih satu SME penerus untuk konten pendamping lama sebelum melepas semua penugasannya.']);
            }
        }
        $newMemberIds = [];
        $newSmeIds = [];

        $this->assignments()->whereNotIn('member_id', array_column($assignments, 'member_id'))->eachById(
            fn (TrainingAssignment $assignment) => $assignment->delete(),
        );

        foreach ($assignments as $assignment) {
            $record = $this->assignments()->withTrashed()->firstOrNew(['member_id' => $assignment['member_id']]);
            $isNewAssignment = ! $record->exists || $record->trashed();
            $record->sme_id = $assignment['sme_id'];
            $record->deleted_at = null;
            $record->save();

            if ($isNewAssignment) {
                $newMemberIds[] = (int) $assignment['member_id'];
            }

            if (! in_array((int) $assignment['sme_id'], $existingSmeIds, true)) {
                $newSmeIds[] = (int) $assignment['sme_id'];
            }
        }

        foreach (array_unique(array_column($assignments, 'sme_id')) as $smeId) {
            $session = $this->smeSessions()->firstOrNew(['sme_id' => $smeId, 'number' => 1]);
            if (! $session->exists || $session->status === SmeTrainingSession::SCHEDULED) {
                $session->scheduled_on = $this->scheduled_on;
                $session->save();
            }
        }

        $newMemberIds = array_values(array_unique($newMemberIds));
        $newSmeIds = array_values(array_unique($newSmeIds));

        DB::afterCommit(function () use ($newMemberIds, $newSmeIds): void {
            foreach ([TrainingRole::Sme->value => $newSmeIds, TrainingRole::Member->value => $newMemberIds] as $role => $ids) {
                User::query()->whereIn('id', $ids)->whereNull('deactivated_at')->each(function (User $user) use ($role): void {
                    $isSme = $role === TrainingRole::Sme->value;
                    TrainingFollowUp::notice(
                        $user,
                        $isSme ? 'Penugasan SME baru' : 'Training baru',
                        $this->title.' · '.$this->scheduled_on->locale('id')->translatedFormat('j F Y'),
                        $isSme ? route('filament.workspace.resources.batch-training.attendance', $this, absolute: false)
                            : route('member.materials', $this, absolute: false),
                        channels: ['push'],
                    );

                    try {
                        Notification::send($user, new TrainingAssignedNotification($this, TrainingRole::from($role)));
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                });
            }
        });
    }

    public function activeContentManagers(): Builder
    {
        return User::query()->where('role', TrainingRole::Sme)->whereNull('deactivated_at')
            ->whereNotNull('email')->whereNotNull('password')
            ->whereIn('id', $this->assignments()->select('sme_id'));
    }

    public function orphanedContentOwners(): Collection
    {
        $managers = $this->activeContentManagers()->pluck('id');
        $multipleSmes = $this->assignments()->distinct()->count('sme_id') > 1;

        return $this->modules()->pluck('authored_by_id')
            ->concat($this->questions()->pluck('authored_by_id'))
            ->concat($this->materials()->pluck('submitted_by_id'))
            ->uniqueStrict()
            ->filter(fn (?int $id): bool => $id === null ? $multipleSmes : ! $managers->contains($id))
            ->values();
    }

    public function transferContent(?int $oldSmeId, int $newSmeId): void
    {
        $this->modules()->where('authored_by_id', $oldSmeId)->reorder()->eachById(
            fn (TrainingModule $module) => $module->update(['authored_by_id' => $newSmeId]),
        );
        $this->questions()->where('authored_by_id', $oldSmeId)->reorder()->eachById(
            fn (TrainingQuestion $question) => $question->update(['authored_by_id' => $newSmeId]),
        );
        $this->materials()->where('submitted_by_id', $oldSmeId)->reorder()->eachById(
            fn (TrainingMaterial $material) => $material->update(['submitted_by_id' => $newSmeId]),
        );
    }
}
