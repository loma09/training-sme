<?php

namespace App\Services;

use App\Enums\TrainingRole;
use App\Models\TrainingAssignment;
use App\Models\TrainingAuditEntry;
use App\Models\TrainingBatch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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

    public static function status(object $review): string
    {
        return match (true) {
            (bool) $review->completed_at => 'Selesai',
            $review->due_on < self::today() => 'Terlambat',
            $review->opens_on > self::today() => 'Terjadwal',
            default => 'Menunggu penilaian',
        };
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
            DB::table('behavior_reviews')->insertOrIgnore(['training_assignment_id' => $assignment->id, 'month' => $month,
                'opens_on' => $day->addMonthsNoOverflow($month - 1)->addDay()->toDateString(),
                'due_on' => $day->addMonthsNoOverflow($month)->toDateString()]);
        }
    }

    public static function notice(User $recipient, string $subject, string $body): bool
    {
        if (! $recipient->hasLoginAccount() || $recipient->deactivated_at) {
            return false;
        }
        try {
            app(TrainingPush::class)->send($recipient, $subject);
        } catch (Throwable $e) {
            report($e);
        }
        try {
            Mail::raw($body, fn ($message) => $message->to($recipient->email)->subject($subject));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    public static function remind(): void
    {
        $today = self::today();
        DB::table('behavior_reviews as r')
            ->join('training_assignments as a', 'r.training_assignment_id', '=', 'a.id')
            ->join('training_batches as b', 'a.training_batch_id', '=', 'b.id')
            ->join('users as u', 'u.id', '=', 'a.member_id')
            ->whereNull('a.deleted_at')->whereNull('b.archived_at')->whereNull('u.deactivated_at')
            ->whereNull('r.completed_at')->where('r.opens_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('r.reminded_on')->orWhere('r.reminded_on', '<', $today))
            ->select('r.*', 'u.manager_id', 'u.name', 'b.title')->lazyById(100, 'r.id', 'id')
            ->each(function (object $row) use ($today): void {
                $manager = User::where('role', TrainingRole::Manager)->whereNull('deactivated_at')->find($row->manager_id);
                if (! $manager) {
                    return;
                }
                if ($row->reminded_on && $row->due_on !== $today && $row->reminded_on > CarbonImmutable::parse($today)->subWeek()->toDateString()) {
                    return;
                }
                if (self::notice($manager, 'Evaluasi bulan '.$row->month.' · '.self::status($row),
                    "Evaluasi penerapan {$row->title} oleh {$row->name} jatuh tempo pada {$row->due_on} WIB. ".route('member.compliance'))) {
                    DB::table('behavior_reviews')->where('id', $row->id)->update(['reminded_on' => $today]);
                }
            });
    }
}
