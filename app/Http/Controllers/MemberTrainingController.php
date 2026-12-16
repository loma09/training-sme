<?php

namespace App\Http\Controllers;

use App\Models\TrainingAssignment;
use App\Models\TrainingAttempt;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use App\Models\TrainingModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $status = in_array($status, ['passed', 'failed', 'untaken', 'overdue'], true) ? $status : 'all';
        $sort = $request->query('sort') === 'oldest' ? 'oldest' : 'newest';
        $direction = $sort === 'oldest' ? 'asc' : 'desc';
        $forMember = fn ($query) => $query->where('member_id', $request->user()->id);

        $trainings = TrainingBatch::query()
            ->whereHas('assignments', function ($query) use ($forMember, $status): void {
                $forMember($query)->withTestStatus($status);
            })
            ->with(['assignments' => fn ($query) => $forMember($query)->with('latestAttempt')])
            ->withCount(['approvedMaterials as materials_count'])
            ->orderBy('scheduled_on', $direction)
            ->orderBy('id', $direction)
            ->paginate(12)
            ->withQueryString();

        $featured = $status === 'all'
            ? $trainings->first(fn (TrainingBatch $batch) => $batch->materials_count > 0)
            : null;
        $featuredMaterial = $featured?->approvedMaterials()->first();

        return Inertia::render('Library', [
            'trainings' => $trainings->getCollection()->map(function (TrainingBatch $batch): array {
                $assignment = $batch->assignments->first();

                return $this->batchView($batch) + [
                    'status' => $assignment?->postTestStatus($batch) ?? 'untaken',
                    'postTestDue' => $this->postTestDueLabel($assignment, $batch),
                ];
            }),
            'filters' => compact('status', 'sort'),
            'featuredId' => $featured?->id,
            'cover' => $featuredMaterial ? route('member.pdf', [$featured, $featuredMaterial->id]) : null,
            'pagination' => [
                'total' => $trainings->total(),
                'current' => $trainings->currentPage(),
                'last' => $trainings->lastPage(),
                'previous' => $trainings->previousPageUrl(),
                'next' => $trainings->nextPageUrl(),
            ],
        ]);
    }

    public function materials(Request $request, TrainingBatch $batch): Response
    {
        $assignment = $this->assignment($request, $batch);
        $materials = $batch->approvedMaterials()->get();
        $materialsByModule = $materials->groupBy('training_module_id');
        $materialLinks = fn ($items) => $items->map(fn (TrainingMaterial $item): array => [
            'id' => $item->id,
            'title' => $item->title,
            'href' => route('member.materials', ['batch' => $batch, 'materi' => $item->id]),
            'pdf' => route('member.pdf', [$batch, $item->id]),
            'original' => $item->source_path ? route('member.original', [$batch, $item->id]) : null,
        ])->values();

        $modules = $batch->modules()->get()
            ->filter(fn (TrainingModule $module): bool => $materialsByModule->has($module->id))
            ->map(fn (TrainingModule $module): array => [
                'id' => $module->id,
                'title' => $module->title,
                'materials' => $materialLinks($materialsByModule->get($module->id)),
            ])->values();
        $generalMaterials = $materialsByModule->get('');
        if ($generalMaterials?->isNotEmpty()) {
            $modules->push(['id' => null, 'title' => 'Materi umum', 'materials' => $materialLinks($generalMaterials)]);
        }

        $requested = $request->integer('materi');
        abort_if($requested && ! $materials->contains('id', $requested), 404);
        $firstModule = $modules->first();

        return Inertia::render('Materials', [
            'batch' => $this->batchView($batch),
            'modules' => $modules,
            'selectedId' => $requested ?: ($firstModule === null ? null : $firstModule['materials']->first()['id']),
            'hasTest' => $batch->questions()->exists(),
            'postTestDue' => $this->postTestDueLabel($assignment, $batch),
            'latestAttempt' => $assignment->attempts()->latest('number')->first()?->only('number', 'score'),
        ]);
    }

    public function pdf(Request $request, TrainingBatch $batch, int $material): BinaryFileResponse
    {
        $this->assignment($request, $batch);
        $file = $batch->approvedMaterials()->findOrFail($material);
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
        $this->assignment($request, $batch);
        $file = $batch->approvedMaterials()->findOrFail($material);
        $disk = Storage::disk('local');
        abort_unless($file->source_path && $disk->exists($file->source_path), 404);

        return $disk->download($file->source_path, null, ['Cache-Control' => 'private, no-store']);
    }

    public function test(Request $request, TrainingBatch $batch): Response
    {
        $assignment = $this->assignment($request, $batch);
        $attempts = $assignment->attempts()->latest('number')->get();
        $latest = $attempts->first();
        $remaining = max(0, TrainingAttempt::ATTEMPT_LIMIT - $attempts->count());
        $passed = $latest && $latest->score >= TrainingAttempt::PASS_SCORE;
        $deadlinePassed = ! $passed && $assignment->postTestDeadlinePassed($batch);
        $questions = $passed || $deadlinePassed || $remaining === 0 ? collect() : $batch->questions()->get();

        return Inertia::render('Test', [
            'batch' => $this->batchView($batch),
            'attempts' => $attempts->map->only('number', 'score'),
            'latest' => $latest?->only('number', 'score'),
            'remaining' => $remaining,
            'passed' => (bool) $passed,
            'deadlinePassed' => $deadlinePassed,
            'postTestDue' => $this->postTestDueLabel($assignment, $batch),
            'passScore' => TrainingAttempt::PASS_SCORE,
            'attemptLimit' => TrainingAttempt::ATTEMPT_LIMIT,
            'questions' => $questions->map->only('id', 'prompt', 'choices'),
            'quizRevision' => $this->quizRevision($questions),
        ]);
    }

    public function submit(Request $request, TrainingBatch $batch): RedirectResponse
    {
        $assignment = $this->assignment($request, $batch);
        $submission = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['required', 'integer', 'min:0'],
            'quiz_revision' => ['sometimes', 'string', 'size:64'],
        ]);
        $answers = $submission['answers'];

        DB::transaction(function () use ($assignment, $batch, $answers, $submission): void {
            $batch = TrainingBatch::query()->lockForUpdate()->findOrFail($batch->id);
            $assignment = TrainingAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $latest = $assignment->attempts()->latest('number')->first();
            abort_if($latest && ($latest->number >= TrainingAttempt::ATTEMPT_LIMIT || $latest->score >= TrainingAttempt::PASS_SCORE), 409, 'Post-test ini sudah ditutup.');

            if ($assignment->postTestDeadlinePassed($batch)) {
                throw ValidationException::withMessages([
                    'answers' => 'Tenggat post-test sudah lewat. Hubungi HR jika perlu perpanjangan.',
                ]);
            }

            $questions = $batch->questions()->get();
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
                'number' => ($latest?->number ?? 0) + 1,
                'score' => intdiv($correct * 100, $questions->count()),
                'answers' => $answers,
            ]);
        });

        return to_route('member.test', $batch);
    }

    private function postTestDueLabel(?TrainingAssignment $assignment, TrainingBatch $batch): ?string
    {
        return $assignment?->postTestDueOn($batch)?->locale('id')->translatedFormat('j F Y');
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
            'materialsCount' => $batch->materials_count,
            'href' => route('member.materials', $batch),
            'testHref' => route('member.test', $batch),
        ];
    }

    private function assignment(Request $request, TrainingBatch $batch): TrainingAssignment
    {
        return $batch->assignments()->where('member_id', $request->user()->id)->firstOrFail();
    }
}
