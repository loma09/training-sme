<?php

namespace App\Models;

use App\Enums\TrainingRole;
use App\Notifications\TrainingAssignedNotification;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

#[Fillable(['title', 'scheduled_on', 'post_test_due_on', 'description', 'training_category_id', 'trainer', 'location', 'post_test_by_module'])]
class TrainingBatch extends Model
{
    public const POST_TEST_TIMEZONE = 'Asia/Jakarta';

    protected $attributes = ['post_test_by_module' => false];

    protected function casts(): array
    {
        return ['scheduled_on' => 'date', 'post_test_due_on' => 'immutable_date', 'post_test_by_module' => 'boolean'];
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
        return $this->materials()->where('status', TrainingMaterial::APPROVED);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(TrainingQuestion::class)->orderBy('position');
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

        $existingSmeIds = $this->assignments()->pluck('sme_id')->unique()->all();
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
            try {
                if ($newSmeIds !== []) {
                    Notification::send(
                        User::query()->whereIn('id', $newSmeIds)->get(),
                        new TrainingAssignedNotification($this, TrainingRole::Sme),
                    );
                }

                if ($newMemberIds !== []) {
                    Notification::send(
                        User::query()->whereIn('id', $newMemberIds)->get(),
                        new TrainingAssignedNotification($this, TrainingRole::Member),
                    );
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
