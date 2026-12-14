<?php

namespace App\Http\Controllers;

use App\Models\TrainingAssignment;
use App\Models\TrainingAttempt;
use App\Models\TrainingBatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberTrainingController extends Controller
{
    public function index(Request $request): View
    {
        $trainings = TrainingBatch::query()
            ->whereHas('assignments', fn ($query) => $query->where('member_id', $request->user()->id))
            ->withCount('materials')
            ->orderByDesc('scheduled_on')
            ->paginate(12);

        return view('member.index', compact('trainings'));
    }

    public function materials(Request $request, TrainingBatch $batch): View
    {
        $assignment = $this->assignment($request, $batch);
        $materials = $batch->materials()->get();
        $requested = $request->integer('materi');
        $material = $requested ? $materials->firstWhere('id', $requested) : $materials->first();
        abort_if($requested && ! $material, 404);

        return view('member.materials', [
            'batch' => $batch,
            'materials' => $materials,
            'material' => $material,
            'hasTest' => $batch->questions()->exists(),
            'latestAttempt' => $assignment->attempts()->latest('number')->first(),
        ]);
    }

    public function pdf(Request $request, TrainingBatch $batch, int $material): BinaryFileResponse
    {
        $this->assignment($request, $batch);
        $file = $batch->materials()->findOrFail($material);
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
        $file = $batch->materials()->findOrFail($material);
        $disk = Storage::disk('local');
        abort_unless($file->source_path && $disk->exists($file->source_path), 404);

        return $disk->download($file->source_path, null, ['Cache-Control' => 'private, no-store']);
    }

    public function test(Request $request, TrainingBatch $batch): View
    {
        $assignment = $this->assignment($request, $batch);
        $attempts = $assignment->attempts()->latest('number')->get();
        $latest = $attempts->first();
        $remaining = max(0, TrainingAttempt::ATTEMPT_LIMIT - $attempts->count());
        $passed = $latest && $latest->score >= TrainingAttempt::PASS_SCORE;

        return view('member.test', [
            'batch' => $batch,
            'attempts' => $attempts,
            'latest' => $latest,
            'remaining' => $remaining,
            'passed' => $passed,
            'questions' => $passed || $remaining === 0 ? collect() : $batch->questions()->get(),
        ]);
    }

    public function submit(Request $request, TrainingBatch $batch): RedirectResponse
    {
        $assignment = $this->assignment($request, $batch);
        $answers = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['required', 'integer', 'min:0'],
        ])['answers'];

        DB::transaction(function () use ($assignment, $batch, $answers): void {
            $assignment = TrainingAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $latest = $assignment->attempts()->latest('number')->first();
            abort_if($latest && ($latest->number >= TrainingAttempt::ATTEMPT_LIMIT || $latest->score >= TrainingAttempt::PASS_SCORE), 409, 'Post-test ini sudah ditutup.');

            $questions = $batch->questions()->get();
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

    private function assignment(Request $request, TrainingBatch $batch): TrainingAssignment
    {
        return $batch->assignments()->where('member_id', $request->user()->id)->firstOrFail();
    }
}
