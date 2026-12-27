<?php

namespace App\Http\Controllers;

use App\Enums\TrainingRole;
use App\Models\TrainingAssignment;
use App\Models\TrainingBatch;
use App\Services\TrainingFollowUp;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FAQRCode\QRCode\Chillerlan;

class SocializationController extends Controller
{
    private function now(): string
    {
        return now(TrainingBatch::POST_TEST_TIMEZONE)->toDateTimeString();
    }

    private function editable(TrainingBatch $batch): TrainingBatch
    {
        $batch = TrainingBatch::whereNull('archived_at')->where('requires_attendance', true)->lockForUpdate()->findOrFail($batch->id);
        Gate::authorize('submitMaterials', $batch);

        return $batch;
    }

    public function index(Request $request, TrainingBatch $batch): Response
    {
        Gate::authorize('viewSmeAttendance', $batch);
        abort_unless($batch->requires_attendance && ! $batch->archived_at, 404);
        $sme = $request->user()->role === TrainingRole::Sme;
        $hasApprovedMaterials = $batch->approvedMaterials()->exists();
        $canEdit = Gate::allows('submitMaterials', $batch);
        $backHref = $request->user()->role === TrainingRole::SuperAdmin
            ? route('filament.admin.resources.batch-training.view', ['record' => $batch])
            : route('filament.workspace.resources.batch-training.view', ['record' => $batch]);
        $roster = $batch->assignments()->when($sme, fn ($q) => $q->where('sme_id', auth()->id()))->whereHas('member', fn ($q) => $q->whereNull('deactivated_at'))->with(['member', 'latestAttempt', 'moduleAttempts'])->get()->keyBy('id');
        $records = TrainingAssignment::briefingRecords($roster->modelKeys());
        $eligible = $roster->map(function (TrainingAssignment $a) use ($batch, $records): ?array {
            $need = $a->briefingRequirement($batch, $records->get($a->id, collect()));
            if (! $need || $need['schedule'] || $a->postTestDeadlinePassed($batch)) {
                return null;
            }

            return ['id' => $a->id, 'name' => $a->member->name, 'reason' => $need['label']];
        })->filter()->values();
        $sessions = DB::table('briefings as b')->join('users as u', 'u.id', '=', 'b.sme_id')->where('b.training_batch_id', $batch->id)
            ->when($sme, fn ($q) => $q->where('b.sme_id', auth()->id()))->orderByDesc('b.starts_at')->get(['b.*', 'u.name']);
        $members = DB::table('briefing_members')->whereIn('briefing_id', $sessions->pluck('id'))->whereIn('training_assignment_id', $roster->keys())->get()->groupBy('briefing_id');
        $items = $sessions->map(function (object $row) use ($members, $roster, $canEdit): array {
            $started = $row->starts_at <= $this->now();
            $active = $started && $row->ends_at > $this->now() && ! $row->cancelled_at;
            $list = $members->get($row->id, collect());
            $qr = null;
            if ($canEdit && $active) {
                $url = URL::temporarySignedRoute('member.check-in', CarbonImmutable::parse($row->ends_at, TrainingBatch::POST_TEST_TIMEZONE), ['session' => $row->id]);
                $qr = (new Chillerlan)->getQRCodeInline($url);
            }

            return ['id' => $row->id, 'sme' => $row->name, 'start' => substr($row->starts_at, 0, 16), 'end' => substr($row->ends_at, 11, 5), 'location' => $row->location,
                'cancelled' => (bool) $row->cancelled_at, 'canCancel' => $canEdit && ! $row->cancelled_at && ! $list->whereNotNull('attendance')->count(),
                'canRecord' => $canEdit && $started && ! $row->cancelled_at, 'qr' => $qr,
                'members' => $list->map(fn (object $m): array => ['id' => $m->id, 'name' => $roster[$m->training_assignment_id]->member->name, 'attendance' => $m->attendance, 'repeat' => (bool) $m->after_attempt_id])->values()];
        });

        return Inertia::render('Briefings', [
            'title' => $batch->title,
            'url' => route('member.briefings', $batch),
            'backHref' => $backHref,
            'sessions' => $items,
            'eligible' => $eligible,
            'canEdit' => $canEdit,
            'hasApprovedMaterials' => $hasApprovedMaterials,
            'isSme' => $sme,
        ]);
    }

    public function schedule(Request $request, TrainingBatch $batch): RedirectResponse
    {
        $data = $request->validate(['start' => ['required', 'date_format:Y-m-d\TH:i'], 'minutes' => ['required', 'integer', 'between:5,480'], 'location' => ['required', 'string', 'max:150'], 'members' => ['required', 'array', 'min:1'], 'members.*' => ['required', 'integer', 'distinct']]);
        $start = CarbonImmutable::parse($data['start'], TrainingBatch::POST_TEST_TIMEZONE);
        $end = $start->addMinutes((int) $data['minutes']);
        DB::transaction(function () use ($batch, $data, $start, $end): void {
            $batch = $this->editable($batch);
            if (! $batch->approvedMaterials()->exists()) {
                throw ValidationException::withMessages(['start' => 'Materi batch harus disetujui HR terlebih dahulu sebelum menjadwalkan sosialisasi.']);
            }
            if ($start->toDateString() < $batch->scheduled_on->toDateString() || $end->isPast() || ! $start->isSameDay($end)) {
                throw ValidationException::withMessages(['start' => 'Pilih sesi yang belum berakhir, dalam satu hari dan mulai tanggal training.']);
            }
            DB::table('users')->where('id', auth()->id())->lockForUpdate()->firstOrFail();
            if (DB::table('briefings')->whereIn('training_batch_id', TrainingBatch::whereNull('archived_at')->select('id'))->where('sme_id', auth()->id())->whereNull('cancelled_at')->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                throw ValidationException::withMessages(['start' => 'Jadwal bertabrakan dengan sesi Anda.']);
            }
            $assignments = $batch->assignments()->whereIn('id', $data['members'])->where('sme_id', auth()->id())->whereHas('member', fn ($q) => $q->whereNull('deactivated_at'))->with('member', 'latestAttempt', 'moduleAttempts')->lockForUpdate()->get();
            abort_unless($assignments->count() === count($data['members']), 403);
            $id = DB::table('briefings')->insertGetId(['training_batch_id' => $batch->id, 'sme_id' => auth()->id(), 'starts_at' => $start, 'ends_at' => $end, 'location' => $data['location'], 'created_at' => now(), 'updated_at' => now()]);
            $records = TrainingAssignment::briefingRecords($assignments->modelKeys());
            foreach ($assignments as $a) {
                $need = $a->briefingRequirement($batch, $records->get($a->id, collect()));
                $due = $a->postTestDueOn($batch);
                if (! $need || $need['schedule'] || ($due && $start->toDateString() > $due->toDateString())) {
                    throw ValidationException::withMessages(['members' => 'Periksa jadwal aktif, tenggat dan sisa percobaan peserta.']);
                }
                DB::table('briefing_members')->insert(['training_assignment_id' => $a->id, 'briefing_id' => $id, 'after_attempt_id' => $need['after']]);
            }
            TrainingFollowUp::audit('Briefing', $id, 'created', $data);
            DB::afterCommit(function () use ($assignments, $batch, $data, $start): void {
                foreach ($assignments as $a) {
                    TrainingFollowUp::notice(
                        $a->member,
                        'Jadwal sosialisasi baru',
                        $batch->title.' · '.$start->format('d/m/Y H:i').' WIB · '.$data['location'].' '.route('member.materials', $batch),
                        route('member.materials', $batch, absolute: false),
                    );
                }
            });
        });

        return to_route('member.briefings', $batch)->with('training_notice', 'Jadwal sosialisasi disimpan.');
    }

    public function update(Request $request, TrainingBatch $batch, int $session): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:cancel,present,absent'], 'member' => ['required_unless:action,cancel', 'integer']]);
        DB::transaction(function () use ($batch, $session, $data): void {
            $batch = $this->editable($batch);
            $q = DB::table('briefings')->where('id', $session)->where('training_batch_id', $batch->id)->where('sme_id', auth()->id())->whereNull('cancelled_at');
            $row = $q->firstOrFail();
            if ($data['action'] === 'cancel') {
                if (DB::table('briefing_members')->where('briefing_id', $session)->whereNotNull('attendance')->exists()) {
                    throw ValidationException::withMessages(['member' => 'Sesi sudah memiliki catatan kehadiran.']);
                }
                $q->update(['cancelled_at' => now(), 'updated_at' => now()]);
                TrainingFollowUp::audit('Briefing', $session, 'cancelled');
                DB::afterCommit(function () use ($batch, $row, $session): void {
                    $invited = DB::table('briefing_members')->where('briefing_id', $session)->select('training_assignment_id');
                    foreach ($batch->assignments()->whereIn('id', $invited)->where('sme_id', $row->sme_id)->with('member')->get() as $assignment) {
                        TrainingFollowUp::notice(
                            $assignment->member,
                            'Sosialisasi dibatalkan',
                            $batch->title.' · '.$row->starts_at.' WIB. Periksa jadwal baru di portal.',
                            route('member.materials', $batch, absolute: false),
                        );
                    }
                });

                return;
            }
            abort_if($row->starts_at > $this->now(), 403);
            $this->record($row, $data['action'], (int) $data['member']);
        });

        return to_route('member.briefings', $batch);
    }

    private function record(object $row, string $action, ?int $member = null): void
    {
        $entry = DB::table('briefing_members as m')->join('training_assignments as a', 'a.id', '=', 'm.training_assignment_id')
            ->where('m.briefing_id', $row->id)->where('a.sme_id', $row->sme_id)->where('a.training_batch_id', $row->training_batch_id)->whereNull('a.deleted_at')
            ->when($member === null, fn ($q) => $q->where('a.member_id', auth()->id()), fn ($q) => $q->where('m.id', $member))->select('m.*')->lockForUpdate()->firstOrFail();
        if ($entry->attendance === $action) {
            return;
        }
        abort_if($member === null && $entry->attendance !== null, 403);
        $used = DB::table('training_attempts')->where('training_assignment_id', $entry->training_assignment_id)->where('id', '>', $entry->after_attempt_id ?? 0)->exists();
        if ($used) {
            throw ValidationException::withMessages(['member' => 'Tes sudah dikerjakan. Kehadiran sesi ini terkunci.']);
        }
        DB::table('briefing_members')->where('id', $entry->id)->update(['attendance' => $action, 'recorded_by_id' => auth()->id(), 'recorded_at' => now()]);
        TrainingFollowUp::audit('BriefingMember', $entry->id, $member === null ? 'check_in' : 'attendance', ['attendance' => $action], ['attendance' => $entry->attendance]);
    }

    public function checkIn(Request $request, int $session): Response|RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return Inertia::render('CheckIn', ['expired' => true]);
        }
        $row = DB::table('briefings')->find($session);
        abort_unless($row, 404);

        return DB::transaction(function () use ($request, $row, $session): Response|RedirectResponse {
            $batch = TrainingBatch::whereNull('archived_at')->where('requires_attendance', true)->lockForUpdate()->findOrFail($row->training_batch_id);
            $row = DB::table('briefings')->whereNull('cancelled_at')->find($session);
            if (! $row || $row->starts_at > $this->now() || $row->ends_at <= $this->now()) {
                return Inertia::render('CheckIn', ['expired' => true]);
            }
            $entry = DB::table('briefing_members as m')->select('m.attendance')->join('training_assignments as a', 'a.id', '=', 'm.training_assignment_id')->where('m.briefing_id', $session)->where('a.sme_id', $row->sme_id)->whereNull('a.deleted_at')->where('a.member_id', auth()->id())->first();
            abort_unless($entry, 403);
            if ($request->isMethod('get')) {
                return Inertia::render('CheckIn', ['title' => $batch->title, 'location' => $row->location, 'url' => $request->fullUrl(), 'attendance' => $entry->attendance]);
            }
            $this->record($row, 'present');

            return to_route('member.materials', $batch)->with('training_notice', 'Kehadiran Anda sudah tercatat.');
        });
    }
}
