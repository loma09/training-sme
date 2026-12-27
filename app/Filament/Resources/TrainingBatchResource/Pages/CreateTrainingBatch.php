<?php

namespace App\Filament\Resources\TrainingBatchResource\Pages;

use App\Filament\Resources\TrainingBatchResource;
use App\Models\TrainingBatch;
use App\Models\TrainingCategory;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\HasWizard;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class CreateTrainingBatch extends CreateRecord
{
    use HasWizard {
        getWizardComponent as baseWizard;
    }

    protected static bool $canCreateAnother = false;

    #[Locked]
    public array $review = [];

    private ?array $previousData = null;

    private bool $discarding = false;

    protected static string $resource = TrainingBatchResource::class;

    public function getTitle(): string
    {
        return 'Buat batch training';
    }

    public function getSubheading(): string
    {
        return 'Draf tersimpan otomatis selama sesi login ini. Peserta baru menerima penugasan setelah batch dibuat.';
    }

    private function draftKey(): string
    {
        return 'training.batch_draft.'.auth()->id();
    }

    protected function afterFill(): void
    {
        if ($draft = session($this->draftKey())) {
            $this->form->fill($draft);
        }
    }

    public function hydrateData(?array $data): void
    {
        $this->previousData = $data;
    }

    public function dehydrateData(?array $data): void
    {
        if ($this->previousData !== null && $data !== $this->previousData && ! $this->record && ! $this->discarding) {
            session()->put($this->draftKey(), $data);
        }
    }

    protected function afterCreate(): void
    {
        session()->forget($this->draftKey());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('discardDraft')->label('Hapus draf')->color('gray')
                ->requiresConfirmation()->modalHeading('Hapus draf batch ini?')
                ->modalDescription('Semua isian akan dikosongkan. Batch yang sudah dibuat tetap tersimpan.')
                ->modalSubmitActionLabel('Hapus draf')
                ->action(function (): void {
                    $this->discarding = true;
                    session()->forget($this->draftKey());
                    $this->redirect(TrainingBatchResource::getUrl('create'));
                }),
        ];
    }

    #[Unexposed]
    public function getWizardComponent(): Component
    {
        return $this->baseWizard()->live(debounce: 700)
            ->nextAction(fn (Action $action) => $action->label('Lanjut'))
            ->previousAction(fn (Action $action) => $action->label('Kembali'));
    }

    protected function getCancelFormAction(): Action
    {
        return Action::make('cancel')->color('gray')->label('Kembali ke daftar')
            ->url(TrainingBatchResource::getUrl('index'));
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Buat batch');
    }

    #[Unexposed]
    public function getSteps(): array
    {
        return [
            Step::make('Informasi')->columns(2)->schema(TrainingBatchResource::informationFields()),
            Step::make('Jadwal dan aturan')->columns(2)->schema(TrainingBatchResource::scheduleFields()),
            Step::make('Peserta dan SME')->schema(TrainingBatchResource::assignmentFields())
                ->afterValidation(function (): void {
                    $rows = $this->data['assignments'];
                    $members = array_column($rows, 'member_id');
                    $smes = array_column($rows, 'sme_id');
                    if (array_intersect($members, $smes)) {
                        throw ValidationException::withMessages(['data.assignments' => 'SME pendamping tidak bisa menjadi peserta di batch yang sama.']);
                    }
                    $people = User::whereKey([...$members, ...$smes])->with('team:id,name')->get();
                    $this->review = [
                        'date' => Carbon::parse($this->data['scheduled_on'])->locale('id')->translatedFormat('j F Y'),
                        'deadline' => filled($this->data['post_test_due_on'] ?? null)
                            ? Carbon::parse($this->data['post_test_due_on'])->locale('id')->translatedFormat('j F Y').', 23.59 WIB'
                            : 'Tanpa tenggat',
                        'category' => TrainingCategory::find($this->data['training_category_id'] ?? null)?->name,
                        'teams' => $people->mapWithKeys(fn (User $user) => [$user->id => $user->team?->name]),
                        'names' => $people->pluck('name', 'id')->all(),
                    ];
                }),
            Step::make('Tinjau')->schema([View::make('filament.pages.training-review')]),
        ];
    }

    protected function handleRecordCreation(array $data): TrainingBatch
    {
        return DB::transaction(function () use ($data): TrainingBatch {
            $batch = TrainingBatch::create([...Arr::except($data, 'assignments'), 'post_test_by_module' => true]);
            $batch->syncAssignments($data['assignments']);

            return $batch;
        });
    }

    protected function getRedirectUrl(): string
    {
        return TrainingBatchResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
