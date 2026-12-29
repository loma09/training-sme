<?php

namespace App\Services;

use App\Enums\TrainingRole;
use App\Jobs\SendTrainingNotice;
use App\Models\TrainingAssignment;
use App\Models\TrainingAuditEntry;
use App\Models\TrainingBatch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Throwable;

class TrainingFollowUp
{
    public static function today(): string
    {
        return today(TrainingBatch::POST_TEST_TIMEZONE)->toDateString();
    }

    public static function audit(string $subject, int $id, string $operation, array $after = [], ?array $before = null): void
    {
        TrainingAuditEntry::create(['actor_id' => auth()->id(), 'subject_type' => $subject, 'subject_id' => $id, 'operation' => $operation, 'after' => $after, 'before' => $before, 'ip_address' => request()->ip()]);
    }

    public static function status(object $review, bool $previousCompleted = true): string
    {
        return match (true) {
            (bool) $review->completed_at => 'Selesai',
            ! $previousCompleted && $review->opens_on <= self::today() => 'Menunggu bulan '.($review->month - 1),
            ! $previousCompleted => 'Terjadwal',
            $review->due_on < self::today() => 'Terlambat',
            $review->opens_on > self::today() => 'Terjadwal',
            default => 'Menunggu penilaian',
        };
    }

    public static function needsCoaching(object $review): bool
    {
        return (int) $review->month === 3 && $review->completed_at && in_array((int) $review->rating, [1, 2], true);
    }

    public static function schedule(TrainingAssignment $assignment, TrainingBatch $batch): void
    {
        $assignment->unsetRelation('latestAttempt')->unsetRelation('moduleAttempts');
        if ($assignment->postTestStatus($batch) !== 'passed') {
            return;
        }
        $pass = $batch->post_test_by_module ? $assignment->moduleAttempts->first() : $assignment->latestAttempt;
        $day = CarbonImmutable::instance($pass->created_at)->setTimezone(TrainingBatch::POST_TEST_TIMEZONE);
        foreach (range(1, 3) as $month) {
            $due = $day->addMonthsNoOverflow($month);
            DB::table('behavior_reviews')->insertOrIgnore([
                'training_assignment_id' => $assignment->id,
                'month' => $month,
                'opens_on' => $due->subDays(7)->toDateString(),
                'due_on' => $due->toDateString(),
            ]);
        }
    }

    public static function notice(User $recipient, string $subject, string $body, string $url = '/member/kepatuhan', ?string $eventId = null, array $channels = ['push', 'mail']): bool
    {
        if (! $recipient->hasLoginAccount() || $recipient->deactivated_at) {
            return false;
        }

        $queued = true;
        foreach ($channels as $channel) {
            try {
                Bus::dispatch(new SendTrainingNotice($recipient->id, $channel, $subject, $body, $url, $eventId));
            } catch (Throwable $error) {
                report($error);
                $queued = false;
            }
        }

        return $queued;
    }

    public static function remind(): void
    {
        $today = self::today();
        $escalateCutoff = CarbonImmutable::parse($today)->subDays(7)->toDateString();
        $hrAdmins = null;

        DB::table('behavior_reviews as r')
            ->join('training_assignments as a', 'r.training_assignment_id', '=', 'a.id')
            ->join('training_batches as b', 'a.training_batch_id', '=', 'b.id')
            ->join('users as u', 'u.id', '=', 'a.member_id')
            ->whereNull('a.deleted_at')->whereNull('u.deactivated_at')
            ->whereNull('r.completed_at')->where('r.opens_on', '<=', $today)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('behavior_reviews as prev')
                    ->whereColumn('prev.training_assignment_id', 'r.training_assignment_id')
                    ->whereRaw('prev.month = r.month - 1')
                    ->whereNull('prev.completed_at');
            })
            ->where(fn ($q) => $q->whereNull('r.reminded_on')
                ->orWhere('r.reminded_on', '<', $today)
                ->orWhere(fn ($esc) => $esc->whereNull('r.escalated_on')->where('r.due_on', '<=', $escalateCutoff)))
            ->select('r.*', 'u.manager_id', 'u.name', 'b.title')->lazyById(100, 'r.id', 'id')
            ->each(function (object $row) use ($today, $escalateCutoff, &$hrAdmins): void {
                $manager = User::where('role', TrainingRole::Manager)->whereNull('deactivated_at')->find($row->manager_id);

                if ($manager && (! $row->reminded_on || $row->due_on === $today || $row->reminded_on <= CarbonImmutable::parse($today)->subWeek()->toDateString())) {
                    if ($row->reminded_on !== $today && self::notice(
                        $manager,
                        'Evaluasi bulan '.$row->month.' · '.self::status($row),
                        "Evaluasi penerapan {$row->title} oleh {$row->name} jatuh tempo pada {$row->due_on} WIB. ".route('member.compliance'),
                        route('member.compliance', absolute: false),
                        "review:{$row->id}:{$today}",
                    )) {
                        DB::table('behavior_reviews')->where('id', $row->id)->update(['reminded_on' => $today]);
                    }
                }

                if ($row->escalated_on === null && $row->due_on <= $escalateCutoff) {
                    $hrAdmins ??= User::query()
                        ->where('role', TrainingRole::HrAdmin->value)
                        ->whereNull('deactivated_at')
                        ->whereNotNull('email')
                        ->whereNotNull('password')
                        ->get();

                    $managerName = $manager?->name ?? 'Belum ada atasan aktif';
                    $notified = false;
                    foreach ($hrAdmins as $hr) {
                        if (self::notice(
                            $hr,
                            'Eskalasi evaluasi terlambat · Bulan '.$row->month,
                            "Evaluasi bulan {$row->month} untuk {$row->name} ({$row->title}, atasan: {$managerName}) melewati jatuh tempo {$row->due_on} WIB lebih dari 7 hari. ".route('member.compliance'),
                            route('member.compliance', absolute: false),
                            "escalation:{$row->id}",
                        )) {
                            $notified = true;
                        }
                    }

                    if ($notified) {
                        DB::table('behavior_reviews')->where('id', $row->id)->update(['escalated_on' => $today]);
                        self::audit('BehaviorReview', (int) $row->id, 'escalated', ['month' => $row->month, 'due_on' => $row->due_on]);
                    }
                }
            });
    }
}
