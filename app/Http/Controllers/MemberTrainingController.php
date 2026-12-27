<?php

namespace App\Http\Controllers;

use App\Models\TrainingAssignment;
use App\Models\TrainingAttempt;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use App\Models\TrainingModule;
use App\Services\TrainingFollowUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberTrainingController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->query('status', 'all');
        $statuses = array_values(array_intersect(['scheduled', 'passed', 'failed', 'untaken', 'overdue'],
            is_string($status) ? explode(',', $status) : []));
        $sort = $request->query('sort') === 'oldest' ? 'oldest' : 'newest';
        $direction = $sort === 'oldest' ? 'asc' : 'desc';
        $query = $request->query('q');
        $search = is_string($query) ? mb_substr(trim($query), 0, 150) : '';
        $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $forMember = fn ($query) => $query->where('member_id', $request->user()->id);
        $today = today(TrainingBatch::POST_TEST_TIMEZONE)->toDateString();
        $assigned = TrainingBatch::query()->whereNull('archived_at')->whereHas('assignments', $forMember);
        $passedCount = (clone $assigned)->whereDate('scheduled_on', '<=', $today)
            ->whereHas('assignments', fn ($query) => $forMember($query)->withTestStatus('passed'))->count();
        $trainings = (clone $assigned)
            ->when($search !== '', fn ($query) => $query->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", [$pattern]))
            ->when($statuses !== [], function ($query) use ($statuses, $today, $forMember): void {
                $query->where(function ($group) use ($statuses, $today, $forMember): void {
                    foreach ($statuses as $status) {
                        $group->orWhere(function ($branch) use ($status, $today, $forMember): void {
                            if ($status === 'scheduled') {
                                $branch->whereDate('scheduled_on', '>', $today);

                                return;
                            }

                            $branch->whereDate('scheduled_on', '<=', $today)
                                ->whereHas('assignments', fn ($query) => $forMember($query)->withTestStatus($status));
                        });
                    }
                });
            })
            ->with(['modules', 'assignments' => fn ($query) => $forMember($query)->with(['latestAttempt', 'moduleAttempts'])])
            ->withCount(['approvedMaterials as materials_count'])
            ->orderBy('scheduled_on', $direction)
            ->orderBy('id', $direction)
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('Library', [
            'trainings' => $trainings->getCollection()->map(function (TrainingBatch $batch): array {
                $assignment = $batch->assignments->first();

                return $this->batchView($batch) + [
                    'status' => $batch->isUpcoming() ? 'scheduled' : ($assignment?->postTestStatus($batch) ?? 'untaken'),
                    'postTestDue' => $this->postTestDueLabel($assignment, $batch),
                ];
            }),
            'filters' => compact('statuses', 'sort', 'search'),
            'passedCount' => $passedCount,
            'featuredTrainings' => $search === '' && ($statuses === [] || $statuses === ['untaken'])
                ? $this->featuredTrainings($request->user()->id, $statuses === ['untaken']) : [],
            'pagination' => [
                'total' => $trainings->total(),
                'current' => $trainings->currentPage(),
                'last' => $trainings->lastPage(),
                'previous' => $trainings->previousPageUrl(),
                'next' => $trainings->nextPageUrl(),
            ],
        ]);
    }

    private function featuredTrainings(int $memberId, bool $untakenOnly): Collection
    {
        $forMember = fn ($query) => $query->where('member_id', $memberId);

        return TrainingBatch::query()
            ->whereNull('archived_at')
            ->whereDate('scheduled_on', '<=', today(TrainingBatch::POST_TEST_TIMEZONE)->toDateString())
            ->whereHas('approvedMaterials')
            ->whereHas('assignments', fn ($query) => $forMember($query)
                ->whereNot(fn ($assignment) => $assignment->withExpiredPostTestDeadline())
                ->whereNot(fn ($assignment) => $assignment->withPassedPostTest())
                ->where(fn ($assignment) => $assignment->whereDoesntHave('attempts')
                    ->when(! $untakenOnly, fn ($eligible) => $eligible
                        ->orWhereHas('trainingBatch', fn ($batch) => $batch->where('post_test_by_module', true)))))
            ->with([
                'assignments' => fn ($query) => $forMember($query)->with('moduleAttempts'),
                'modules:id,training_batch_id,title,position',
                'approvedMaterials:id,training_batch_id,training_module_id',
            ])
            ->orderByDesc('scheduled_on')->orderByDesc('id')->lazy(24)
            ->map(fn (TrainingBatch $batch): ?array => $this->featuredTraining($batch))
            ->filter()->take(12)->values()->collect();
    }

    private function featuredTraining(TrainingBatch $batch): ?array
    {
        $assignment = $batch->assignments->first();
        $cover = $batch->approvedMaterials->first();
        $nextModule = null;
        $progress = null;
        $resume = false;

        if ($batch->post_test_by_module) {
            $results = $assignment->moduleResults($batch);
            $nextModuleId = $results->search(fn (array $result): bool => $result['status'] !== 'passed');
            if ($nextModuleId === false || $results->get($nextModuleId)['attempts'] >= $assignment->attemptLimit($nextModuleId)) {
                return null;
            }

            $nextModule = $batch->modules->firstWhere('id', $nextModuleId);
            $passed = $results->where('status', 'passed')->count();
            $resume = $passed > 0 || $results->get($nextModuleId)['attempts'] > 0;
            $progress = ['passed' => $passed, 'total' => $results->count()];
            $cover = $batch->approvedMaterials->firstWhere('training_module_id', $nextModuleId);
            if ($cover === null && ! $resume) {
                $cover = $batch->approvedMaterials->firstWhere('training_module_id', null);
            }
        }

        if ($cover === null) {
            return null;
        }

        $batch->materials_count = $batch->approvedMaterials->count();

        return array_replace($this->batchView($batch), [
            'cover' => route('member.pdf', [$batch, $cover->id]),
            'href' => $nextModule ? route('member.materials', ['batch' => $batch, 'materi' => $cover->id]) : route('member.materials', $batch),
            'nextModuleTitle' => $nextModule?->title,
            'moduleProgress' => $progress,
            'resume' => $resume,
        ]);
    }

    public function materials(Request $request, TrainingBatch $batch): Response
    {
        $assignment = $this->assignment($request, $batch);
        $briefing = $assignment->postTestDeadlinePassed($batch) ? null : $assignment->briefingRequirement($batch);
        if ($batch->isUpcoming()) {
            if ($request->filled('materi')) {
                $this->ensureStarted($batch);
            }

            return Inertia::render('Materials', [
                'batch' => $this->batchView($batch),
                'modules' => [],
                'briefing' => $briefing,
                'hasTest' => false,
                'postTestDue' => $this->postTestDueLabel($assignment, $batch),
            ]);
        }

        $deadlinePassed = $assignment->postTestDeadlinePassed($batch);
        $materials = $batch->approvedMaterials()->with('publishedVersion')->get()->map->forParticipant();
        $materialsByModule = $materials->groupBy('training_module_id');
        $read = $this->readMaterials($assignment, $materials);
        $materialLinks = fn (Collection $items): Collection => $items->map(fn (TrainingMaterial $item): array => [
            'id' => $item->id,
            'title' => $item->title,
            'href' => route('member.materials', ['batch' => $batch, 'materi' => $item->id]),
            'pdf' => route('member.pdf', [$batch, $item->id]),
            'original' => $item->source_path ? route('member.original', [$batch, $item->id]) : null,
            'version' => $item->version,
            'read' => $read->has($item->id),
            'completeHref' => route('member.material.complete', [$batch, $item->id]),
        ])->values();

        $batch->load(['modules' => fn ($query) => $query->withCount('questions')]);
        $moduleResults = $batch->post_test_by_module ? $assignment->moduleResults($batch) : null;
        $locked = $this->moduleLocks($assignment, $batch);
        $modules = $batch->modules
            ->filter(fn (TrainingModule $module): bool => $batch->post_test_by_module || $materialsByModule->has($module->id))
            ->map(function (TrainingModule $module) use ($batch, $moduleResults, $materialsByModule, $read, $locked, $materialLinks, $deadlinePassed, $briefing): array {
                $items = $materialsByModule->get($module->id, collect());
                $result = $moduleResults?->get($module->id);
                $lockedBy = $locked[$module->id] ?? null;
                $hasTest = $result !== null && ($result['attempts'] > 0 || ($module->questions_count > 0 && $items->isNotEmpty()));
                $needsReading = $hasTest && $result['status'] !== 'passed'
                    && $items->contains(fn (TrainingMaterial $item): bool => ! $read->has($item->id));

                $hasResult = ($result['attempts'] ?? 0) > 0;
                $closed = $deadlinePassed && ($result['status'] ?? null) !== 'passed';

                return [
                    'id' => $module->id,
                    'title' => $module->title,
                    'lockedBy' => $lockedBy,
                    'needsReading' => $needsReading,
                    'testClosed' => $closed,
                    'testHref' => ($closed || $lockedBy !== null || $briefing ? $hasResult : ($hasTest && ! $needsReading))
                        ? $this->testUrl($batch, $module) : null,
                    'result' => $result,
                    'materials' => $lockedBy === null ? $materialLinks($items) : collect(),
                ];
            })->values();
        $generalMaterials = $materialsByModule->get('');
        if ($generalMaterials?->isNotEmpty()) {
            $modules->push(['id' => null, 'title' => 'Materi umum', 'materials' => $materialLinks($generalMaterials)]);
        }

        $requested = $request->integer('materi');
        if ($requested) {
            $requestedMaterial = $materials->firstWhere('id', $requested);
            abort_unless($requestedMaterial, 404);
            $this->ensureModuleUnlocked($locked, $requestedMaterial->training_module_id);
        }
        $firstAvailable = $modules->first(fn (array $module): bool => $module['materials']->isNotEmpty());
        $latest = $batch->post_test_by_module ? null : $assignment->latestAttempt;
        $hasTest = ! $batch->post_test_by_module && $batch->questions()->whereNull('training_module_id')->exists();

        return Inertia::render('Materials', [
            'batch' => $this->batchView($batch),
            'modules' => $modules,
            'briefing' => $briefing,
            'selectedId' => $requested ?: ($firstAvailable === null ? null : $firstAvailable['materials']->first()['id']),
            'hasTest' => $hasTest,
            'testClosed' => $deadlinePassed && ($latest?->score ?? -1) < $batch->pass_score,
            'testLocked' => $briefing || $hasTest && ($latest?->score ?? -1) < $batch->pass_score
                && $materials->contains(fn (TrainingMaterial $item): bool => ! $read->has($item->id)),
            'moduleProgress' => $moduleResults === null ? null : [
                'passed' => $moduleResults->where('status', 'passed')->count(),
                'total' => $moduleResults->count(),
            ],
            'postTestDue' => $this->postTestDueLabel($assignment, $batch),
            'latestAttempt' => $latest?->only('number', 'score'),
        ]);
    }

    public function pdf(Request $request, TrainingBatch $batch, int $material): BinaryFileResponse
    {
        $assignment = $this->assignment($request, $batch);
        $this->ensureStarted($batch);
        $file = $batch->approvedMaterials()->with('publishedVersion')->findOrFail($material)->forParticipant();
        $this->ensureModuleUnlocked($this->moduleLocks($assignment, $batch), $file->training_module_id);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($file->pdf_path), 404);

        return response()->file($disk->path($file->pdf_path), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function original(Request $request, TrainingBatch $batch, int $material): StreamedResponse
    {
        $assignment = $this->assignment($request, $batch);
        $this->ensureStarted($batch);
        $file = $batch->approvedMaterials()->with('publishedVersion')->findOrFail($material)->forParticipant();
        $this->ensureModuleUnlocked($this->moduleLocks($assignment, $batch), $file->training_module_id);
        $disk = Storage::disk('local');
        abort_unless($file->source_path && $disk->exists($file->source_path), 404);

        return $disk->download($file->source_path, null, ['Cache-Control' => 'private, no-store']);
    }

    public function completeMaterial(Request $request, TrainingBatch $batch, int $material): RedirectResponse
    {
        DB::transaction(function () use ($request, $batch, $material): void {
            $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($batch->id);
            $assignment = $this->assignment($request, $batch);
            $this->ensureStarted($batch);
            $file = $batch->approvedMaterials()->with('publishedVersion')->findOrFail($material)->forParticipant();
            $this->ensureModuleUnlocked($this->moduleLocks($assignment, $batch), $file->training_module_id);
            abort_unless(Storage::disk('local')->exists($file->pdf_path), 404);

            $data = $request->validate(['version' => ['required', 'integer']]);
            if ((int) $data['version'] !== $file->version) {
                throw ValidationException::withMessages(['version' => 'Materi sudah diperbarui. Muat ulang sebelum melanjutkan.']);
            }

            DB::table('training_material_reads')->insertOrIgnore([
                'training_assignment_id' => $assignment->id,
                'training_material_id' => $file->id,
                'version' => $file->version,
                'completed_at' => now(),
            ]);
        });

        return redirect()->route('member.materials', ['batch' => $batch, 'materi' => $material]);
    }

    public function test(Request $request, TrainingBatch $batch, ?TrainingModule $module = null): Response
    {
        $assignment = $this->assignment($request, $batch);
        $this->ensureTestScope($batch, $module);
        $this->ensureStarted($batch);
        $locks = $this->moduleLocks($assignment, $batch);
        $attempts = $assignment->attempts()->where('training_module_id', $module?->id)->latest('number')->get();
        $latest = $attempts->first();
        if ($latest === null) {
            $this->ensureModuleUnlocked($locks, $module?->id);
        }
        $blocked = $module !== null && isset($locks[$module->id]);
        $attemptLimit = $assignment->attemptLimit($module?->id);
        $remaining = $blocked ? 0 : max(0, $attemptLimit - $attempts->count());
        $passed = $latest && $latest->score >= $batch->pass_score;
        $deadlinePassed = ! $passed && $assignment->postTestDeadlinePassed($batch);
        $briefing = $passed || $deadlinePassed || ! $remaining ? null : $assignment->briefingRequirement($batch);
        if (! $latest && $briefing) {
            abort(403, 'Hadir dalam sosialisasi terlebih dahulu.');
        }
        if (! $briefing && ! $passed && ! $deadlinePassed && $remaining > 0) {
            $this->ensureMaterialsRead($assignment, $batch, $module);
        }
        $questions = $briefing || $passed || $deadlinePassed || $remaining === 0
            ? collect() : $this->availableQuestions($batch, $module);
        $history = $attempts->values()->map(fn (TrainingAttempt $attempt, int $index): array => [
            'number' => $module === null ? $attempt->number : $attempts->count() - $index,
            'score' => $attempt->score,
        ]);

        $results = $passed && $module !== null ? $assignment->moduleResults($batch) : collect();
        $nextModule = $passed && $module !== null ? $batch->modules
            ->first(fn (TrainingModule $item): bool => ! isset($locks[$item->id])
                && $results->get($item->id)['status'] !== 'passed') : null;
        $nextMaterial = $nextModule === null ? null : $batch->approvedMaterials()->where('training_module_id', $nextModule->id)->first();

        return Inertia::render('Test', [
            'nextModule' => $nextMaterial === null ? null : [
                'title' => $nextModule->title,
                'href' => route('member.materials', ['batch' => $batch, 'materi' => $nextMaterial->id]),
            ],
            'attemptToken' => $questions->isEmpty() ? null : $this->attemptToken($assignment, $module, $attempts->count() + 1),
            'batch' => array_replace($this->batchView($batch), ['testHref' => $this->testUrl($batch, $module)]),
            'moduleTitle' => $module?->title,
            'attempts' => $history,
            'latest' => $history->first(),
            'remaining' => $remaining,
            'briefing' => $briefing,
            'passed' => (bool) $passed,
            'deadlinePassed' => $deadlinePassed,
            'postTestDue' => $this->postTestDueLabel($assignment, $batch),
            'passScore' => $batch->pass_score,
            'attemptLimit' => $attemptLimit,
            'questions' => $questions->map->only('id', 'prompt', 'choices'),
            'quizRevision' => $this->quizRevision($questions),
        ]);
    }

    public function submit(Request $request, TrainingBatch $batch, ?TrainingModule $module = null): RedirectResponse
    {
        $assignment = $this->assignment($request, $batch);
        $this->ensureStarted($batch);
        $submission = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['required', 'integer', 'min:0'],
            'quiz_revision' => ['sometimes', 'string', 'size:64'],
            'attempt_token' => ['required', 'string', 'size:64'],
        ], [
            'attempt_token.required' => 'Muat ulang halaman post-test sebelum mengirim jawaban.',
            'attempt_token.size' => 'Muat ulang halaman post-test sebelum mengirim jawaban.',
        ]);
        $answers = $submission['answers'];

        DB::transaction(function () use ($assignment, $batch, $module, $answers, $submission): void {
            $batch = TrainingBatch::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($batch->id);
            $assignment = TrainingAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $this->ensureTestScope($batch, $module);
            $this->ensureStarted($batch);
            $attempts = $assignment->attempts()->where('training_module_id', $module?->id)->latest('number')->get(['number', 'score']);
            $token = $submission['attempt_token'];
            for ($number = 1; $number <= $attempts->count(); $number++) {
                if (hash_equals($this->attemptToken($assignment, $module, $number), $token)) {
                    return;
                }
            }

            $this->ensureModuleUnlocked($this->moduleLocks($assignment, $batch), $module?->id);
            $latest = $attempts->first();
            abort_if($attempts->count() >= $assignment->attemptLimit($module?->id) || ($latest && $latest->score >= $batch->pass_score),
                409, 'Post-test ini sudah ditutup.');

            abort_if($assignment->briefingRequirement($batch) !== null, 403, 'Ikuti sosialisasi sebelum mengerjakan tes.');
            if ($assignment->postTestDeadlinePassed($batch)) {
                throw ValidationException::withMessages([
                    'answers' => 'Tenggat post-test sudah lewat. Hubungi HR jika perlu perpanjangan.',
                ]);
            }

            $this->ensureMaterialsRead($assignment, $batch, $module);
            if (! hash_equals($this->attemptToken($assignment, $module, $attempts->count() + 1), $token)) {
                throw ValidationException::withMessages(['attempt_token' => 'Percobaan ini sudah berubah. Buka kembali post-test untuk melanjutkan.']);
            }

            $questions = $this->availableQuestions($batch, $module);
            if (isset($submission['quiz_revision']) && ! hash_equals($this->quizRevision($questions), $submission['quiz_revision'])) {
                throw ValidationException::withMessages([
                    'quiz_revision' => 'Soal post-test baru saja diperbarui. Silakan jawab ulang soal yang sekarang.',
                ]);
            }

            if ($questions->isEmpty() || $questions->count() !== count($answers)) {
                throw ValidationException::withMessages(['answers' => 'Jawab semua soal sebelum mengirim.']);
            }

            $correct = 0;
            foreach ($questions as $question) {
                $choice = $answers[$question->id] ?? null;
                if ($choice === null || ! array_key_exists($choice, $question->choices)) {
                    throw ValidationException::withMessages(['answers' => 'Ada pilihan jawaban yang tidak sesuai.']);
                }
                $correct += (int) ((int) $choice === $question->correct_index);
            }

            $assignment->attempts()->create([
                'number' => $assignment->attempts()->max('number') + 1,
                'training_module_id' => $module?->id,
                'pass_score' => $batch->pass_score,
                'score' => intdiv($correct * 100, $questions->count()),
                'answers' => $answers,
                'question_snapshot' => $questions->map->only('id', 'prompt', 'choices', 'correct_index')->all(),
            ]);
            TrainingFollowUp::schedule($assignment, $batch);
        });

        return redirect()->to($this->testUrl($batch, $module));
    }

    private function moduleLocks(TrainingAssignment $assignment, TrainingBatch $batch): array
    {
        if (! $batch->post_test_by_module) {
            return [];
        }

        $locked = [];
        $prerequisite = null;
        foreach ($assignment->moduleResults($batch) as $id => $module) {
            if ($prerequisite !== null) {
                $locked[$id] = $prerequisite;
            }
            if ($module['status'] !== 'passed') {
                $prerequisite ??= $module['name'];
            }
        }

        return $locked;
    }

    private function ensureModuleUnlocked(array $locked, ?int $moduleId): void
    {
        if ($moduleId !== null && isset($locked[$moduleId])) {
            abort(403, 'Lulus modul '.$locked[$moduleId].' untuk membuka modul ini.');
        }
    }

    private function readMaterials(TrainingAssignment $assignment, Collection $materials): Collection
    {
        $versions = DB::table('training_material_reads')->where('training_assignment_id', $assignment->id)
            ->whereIn('training_material_id', $materials->pluck('id'))
            ->get(['training_material_id', 'version'])->groupBy('training_material_id');

        return $materials->filter(fn (TrainingMaterial $material): bool => $versions->get($material->id, collect())
            ->contains(fn (object $row): bool => (int) $row->version === $material->version))->keyBy('id');
    }

    private function ensureMaterialsRead(TrainingAssignment $assignment, TrainingBatch $batch, ?TrainingModule $module): void
    {
        $materials = $batch->approvedMaterials()
            ->when($module !== null, fn ($query) => $query->where('training_module_id', $module->id))
            ->with('publishedVersion')->get()->map->forParticipant();

        abort_if($this->readMaterials($assignment, $materials)->count() !== $materials->count(), 403,
            'Selesaikan semua materi sebelum membuka post-test.');
    }

    private function ensureStarted(TrainingBatch $batch): void
    {
        abort_if($batch->isUpcoming(), 403, 'Training dibuka pada tanggal jadwal pukul 00.00 WIB.');
    }

    private function ensureTestScope(TrainingBatch $batch, ?TrainingModule $module): void
    {
        abort_if($batch->post_test_by_module !== ($module !== null)
            || ($module !== null && (int) $module->training_batch_id !== (int) $batch->id), 404);
    }

    private function testUrl(TrainingBatch $batch, ?TrainingModule $module): string
    {
        return $module === null ? route('member.test', $batch) : route('member.module.test', [$batch, $module]);
    }

    private function availableQuestions(TrainingBatch $batch, ?TrainingModule $module): Collection
    {
        if ($module !== null && ! $batch->approvedMaterials()->where('training_module_id', $module->id)->exists()) {
            return collect();
        }

        return $batch->questions()->where('training_module_id', $module?->id)->get();
    }

    private function postTestDueLabel(?TrainingAssignment $assignment, TrainingBatch $batch): ?string
    {
        return $assignment?->postTestDueOn($batch)?->locale('id')->translatedFormat('j F Y');
    }

    private function attemptToken(TrainingAssignment $assignment, ?TrainingModule $module, int $number): string
    {
        return hash_hmac('sha256', "training-attempt:{$assignment->id}:".($module?->id ?? 0).":{$number}", config('app.key'));
    }

    private function quizRevision(iterable $questions): string
    {
        $content = collect($questions)->map->only('id', 'prompt', 'choices', 'correct_index');

        return hash_hmac('sha256', $content->toJson(), config('app.key'));
    }

    private function batchView(TrainingBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'title' => $batch->title,
            'description' => $batch->description,
            'scheduled' => $batch->scheduled_on->locale('id')->translatedFormat('j F Y'),
            'scheduledDate' => $batch->scheduled_on->toDateString(),
            'upcoming' => $batch->isUpcoming(),
            'materialsCount' => $batch->materials_count,
            'href' => route('member.materials', $batch),
            'testHref' => route('member.test', $batch),
        ];
    }

    private function assignment(Request $request, TrainingBatch $batch): TrainingAssignment
    {
        abort_if($batch->archived_at !== null, 404);

        return $batch->assignments()->where('member_id', $request->user()->id)->firstOrFail();
    }
}
