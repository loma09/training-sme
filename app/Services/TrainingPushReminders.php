<?php

namespace App\Services;

use App\Models\TrainingAssignment;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TrainingPushReminders
{
    public function send(): void
    {
        $now = CarbonImmutable::now(TrainingBatch::POST_TEST_TIMEZONE);
        $this->briefings($now);
        $this->coursework($now);
    }

    private function coursework(CarbonImmutable $now): void
    {
        $tomorrow = $now->addDay()->toDateString();
        $assignments = TrainingAssignment::query()
            ->whereIn('member_id', DB::table('training_push_subscriptions')->select('user_id'))
            ->whereHas('trainingBatch', fn ($batch) => $batch->whereNull('archived_at')
                ->where('scheduled_on', '<=', $tomorrow))
            ->whereNot(fn ($query) => $query->withExpiredPostTestDeadline())
            ->with(['member', 'trainingBatch.modules', 'trainingBatch.approvedMaterials.publishedVersion', 'latestAttempt', 'moduleAttempts']);

        foreach ($assignments->lazyById(100) as $assignment) {
            $batch = $assignment->trainingBatch;
            if ($assignment->postTestStatus($batch) === 'passed') {
                continue;
            }

            $due = $assignment->postTestDueOn($batch);
            if ($now->hour >= 8 && $due?->toDateString() === $tomorrow) {
                $this->once($assignment->member, "deadline:{$assignment->id}:{$tomorrow}",
                    'Post-test berakhir besok', $batch->title.' · Selesaikan paling lambat '.$due->format('d/m/Y').' pukul 23.59 WIB.',
                    route('member.materials', $batch, absolute: false));
            }

            if (! $batch->isUpcoming() && $batch->approvedMaterials->isNotEmpty()) {
                $this->materials($assignment, $batch);
            }
        }
    }

    private function materials(TrainingAssignment $assignment, TrainingBatch $batch): void
    {
        $moduleId = $assignment->pendingModuleId($batch);
        $available = $batch->approvedMaterials
            ->filter(fn (TrainingMaterial $item): bool => ! $batch->post_test_by_module
                || $item->training_module_id === null || $item->training_module_id === $moduleId)
            ->map->forParticipant()->pluck('version', 'id')->all();

        $key = "training:materials:{$assignment->id}";
        $sent = Cache::get($key, []);
        $new = array_diff_assoc($available, $sent);
        if (! $new) {
            return;
        }

        $completed = DB::table('training_material_reads')->where('training_assignment_id', $assignment->id)
            ->whereIn('training_material_id', array_keys($new))->get(['training_material_id', 'version']);
        foreach ($completed as $read) {
            if ($new[$read->training_material_id] == $read->version) {
                unset($new[$read->training_material_id]);
            }
        }

        if (! $new || TrainingFollowUp::notice($assignment->member, 'Materi siap dipelajari',
            $batch->title.' · '.count($new).' materi tersedia. Buka training untuk mulai belajar.',
            route('member.materials', $batch, absolute: false), channels: ['push'])) {
            Cache::put($key, $available + $sent, now()->addYear());
        }
    }

    private function briefings(CarbonImmutable $now): void
    {
        $sessions = DB::table('briefings as b')
            ->join('briefing_members as m', 'm.briefing_id', '=', 'b.id')
            ->join('training_assignments as a', 'a.id', '=', 'm.training_assignment_id')
            ->join('training_batches as t', 't.id', '=', 'b.training_batch_id')
            ->whereColumn('a.training_batch_id', 'b.training_batch_id')
            ->whereColumn('a.sme_id', 'b.sme_id')
            ->whereNull('a.deleted_at')->whereNull('t.archived_at')->whereNull('b.cancelled_at')
            ->whereNull('m.attendance')->where('t.requires_attendance', true)
            ->where('b.starts_at', '>', $now->toDateTimeString())
            ->where('b.starts_at', '<=', $now->addMinutes(30)->toDateTimeString())
            ->select('m.id', 'b.id as session_id', 'b.starts_at', 'b.location', 't.title', 't.id as batch_id', 'a.member_id', 'b.sme_id');

        $sessions->chunkById(100, function ($rows): void {
            $users = User::whereIn('id', $rows->pluck('member_id')->merge($rows->pluck('sme_id')))
                ->whereIn('id', DB::table('training_push_subscriptions')->select('user_id'))->get()->keyBy('id');
            foreach ($rows as $row) {
                $body = $row->title.' · '.substr($row->starts_at, 11, 5).' WIB · '.$row->location;
                foreach ([$row->member_id => 'member.materials', $row->sme_id => 'member.briefings'] as $id => $route) {
                    if ($users->has($id)) {
                        $this->once($users->get($id), "briefing:{$row->session_id}", 'Sosialisasi segera dimulai',
                            $body, route($route, $row->batch_id, absolute: false));
                    }
                }
            }
        }, 'm.id', 'id');
    }

    private function once(User $user, string $event, string $subject, string $body, string $url): void
    {
        $key = "training:queued:{$user->id}:{$event}";
        if (Cache::add($key, true, now()->addDays(2))
            && ! TrainingFollowUp::notice($user, $subject, $body, $url, $event, channels: ['push'])) {
            Cache::forget($key);
        }
    }
}
