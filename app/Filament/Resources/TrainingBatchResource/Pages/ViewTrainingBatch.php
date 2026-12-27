<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Enums\TrainingRole;
use App\Filament\Resources\TrainingBatchResource;
use App\Models\SmeTrainingSession;
use App\Models\TrainingAssignment;
use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Facades\Gate;

class ViewTrainingBatch extends Page
{
    use InteractsWithRecord;

    protected static string $resource = TrainingBatchResource::class;

    protected static ?string $breadcrumb = 'Detail batch';

    protected string $view = 'filament.pages.training-batch';

    #[Unexposed]
    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        Gate::authorize('view', $this->record);
    }

    public static function canAccess(array $parameters = []): bool
    {
        $batch = $parameters['record'] ?? null;

        return $batch instanceof TrainingBatch && Gate::allows('view', $batch);
    }

    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        return [...$this->getResourceBreadcrumbs(), $this->getBreadcrumb()];
    }

    public function getTitle(): string
    {
        return $this->getRecord()->title;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('editBatch')->label('Edit batch')->color('gray')
                ->visible(fn () => Gate::allows('update', $this->getRecord()))
                ->url(fn () => $this->getResourceUrl('edit')),
            Action::make('results')->label('Lihat hasil')->url(fn () => $this->getResourceUrl('results')),
        ];
    }

    protected function getViewData(): array
    {
        $batch = $this->getRecord();
        $isSme = auth()->user()->role === TrainingRole::Sme;
        $roster = $batch->assignments()->when($isSme, fn ($q) => $q->where('sme_id', auth()->id()));
        $smes = (clone $roster)->distinct()->pluck('sme_id');
        $present = $batch->smeSessions()->whereIn('sme_id', $smes)
            ->where('status', SmeTrainingSession::ATTENDED)->distinct()->count('sme_id');
        $smeCount = $smes->count();
        $batch->load(['modules' => fn ($q) => $q->withCount('questions')]);
        $modules = $batch->modules->count();
        $perModule = $batch->post_test_by_module;
        $published = $batch->approvedMaterials()->reorder()->distinct()->pluck('training_module_id');
        $covered = $batch->modules->whereIn('id', $published)->count();
        $reviews = $batch->materials()->reorder()->whereIn('status', [TrainingMaterial::PENDING, TrainingMaterial::REJECTED])
            ->when($isSme, fn ($q) => $q->where('submitted_by_id', auth()->id()))
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $pending = $reviews->get(TrainingMaterial::PENDING, 0);
        $rejected = $reviews->get(TrainingMaterial::REJECTED, 0);
        $tested = $batch->modules->where('questions_count', '>', 0)->count();
        $hasTest = $perModule ? $modules > 0 && $tested === $modules
            : $batch->questions()->whereNull('training_module_id')->exists();

        $steps = [];
        $add = function (string $title, bool $done, string $hint, string $page) use (&$steps, $batch): void {
            $steps[] = [
                'title' => $title, 'done' => $done, 'hint' => $hint,
                'href' => $page === 'briefings' ? route('member.briefings', $batch) : $this->getResourceUrl($page),
            ];
        };

        $attendance = $smeCount ? "$present dari $smeCount SME hadir." : 'Belum ada pendamping. HR perlu menetapkan peserta dan SME.';
        if ($present < $smeCount) {
            $attendance .= $batch->isUpcoming() ? ' HR dapat mencatat kehadiran mulai tanggal training.' : ' HR perlu memeriksa kehadiran atau jadwal pengganti.';
        }
        $add('Kehadiran SME', $smeCount > 0 && $present === $smeCount, $attendance, 'attendance');
        if ($perModule || $modules > 0) {
            $add('Modul', $modules > 0, $modules ? "$modules modul terdaftar." : 'SME yang hadir dapat menambahkan modul pertama.', 'modules');
        }
        $materialHint = $perModule ? "$covered dari $modules modul memiliki materi yang disetujui." : $batch->approvedMaterials()->count().' materi disetujui.';
        if ($pending) {
            $materialHint .= " $pending materi menunggu tinjauan HR.";
        }
        if ($rejected) {
            $materialHint .= " $rejected materi perlu direvisi SME.";
        }
        if ($reviews->isEmpty() && $published->isEmpty()) {
            $materialHint = 'SME mengunggah materi untuk ditinjau HR.';
        }
        $add('Materi dan persetujuan HR', $reviews->isEmpty() && ($perModule ? $modules > 0 && $covered === $modules : $published->isNotEmpty()), $materialHint, 'materials');
        if (Gate::allows('viewQuestions', $batch)) {
            $add('Soal post-test', $hasTest, $perModule
                ? ($modules ? "$tested dari $modules modul memiliki soal." : 'SME perlu membuat modul sebelum menambahkan soal.')
                : ($hasTest ? 'Soal tes akhir tersedia.' : 'SME belum menambahkan soal tes akhir.'), 'questions');
        }

        if ($batch->requires_attendance && ! $batch->archived_at) {
            $active = (clone $roster)->whereHas('member', fn ($q) => $q->whereNull('deactivated_at'))
                ->with(['latestAttempt', 'moduleAttempts'])->get();
            $records = TrainingAssignment::briefingRecords($active->modelKeys());
            $waiting = $active->filter(function ($assignment) use ($records, $batch) {
                $need = $assignment->briefingRequirement($batch, $records->get($assignment->id, collect()));

                return $need && ! $need['schedule'] && ! $assignment->postTestDeadlinePassed($batch);
            })->count();
            $add('Jadwal sosialisasi', ! $waiting, $waiting ? "$waiting peserta menunggu jadwal dari SME." : 'Tidak ada peserta yang menunggu jadwal.', 'briefings');
        }

        return [
            'batch' => $batch, 'steps' => $steps,
            'next' => collect($steps)->search(fn ($step) => ! $step['done']),
            'complete' => collect($steps)->where('done', true)->count(),
            'isSme' => $isSme, 'participants' => (clone $roster)->count(),
            'passed' => $roster->withPassedPostTest()->count(),
            'transition' => Gate::allows('viewResults', $batch) ? $this->getResourceUrl('transition') : null,
        ];
    }
}
