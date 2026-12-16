<?php

namespace App\Livewire\Classrooms;

use App\Actions\Aptitudes\SaveAptitudes;
use App\Models\Aptitude;
use App\Models\Classroom;
use App\Models\User;
use App\Support\AptitudeCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class AptitudeEditor extends Component
{
    #[Locked]
    public Classroom $classroom;

    /**
     * The list on the screen. An id says which saved aptitude the line edits; the server ignores ids of other classes.
     *
     * @var list<array{id: int|null, name: string, description: string}>
     */
    public array $aptitudes = [];

    /** @var list<int> The aptitudes in use when the list was opened: the ones the teacher can take off. */
    #[Locked]
    public array $openedIds = [];

    public function mount(Classroom $classroom): void
    {
        Gate::authorize('manageTrail', $classroom);

        $this->classroom = $classroom;

        $saved = $classroom->aptitudes()->inUse()->get();

        $this->openedIds = $saved->modelKeys();
        $this->aptitudes = $saved->isEmpty()
            ? array_map(fn (array $starter): array => ['id' => null, ...$starter], AptitudeCatalog::STARTER)
            : $saved->map($this->line(...))->all();
    }

    public function addAptitude(): void
    {
        if (count($this->aptitudes) < Aptitude::MAX_PER_CLASSROOM) {
            $this->aptitudes[] = ['id' => null, 'name' => '', 'description' => ''];
            $this->dispatch('focus-on', id: 'aptitudes.'.array_key_last($this->aptitudes).'.name');
        }
    }

    public function removeAptitude(int $index): void
    {
        unset($this->aptitudes[$index]);

        $this->aptitudes = array_values($this->aptitudes);
    }

    /**
     * Swap an aptitude with its neighbour: -1 moves it up, 1 moves it down.
     */
    public function moveAptitude(int $index, int $offset): void
    {
        $target = $index + ($offset < 0 ? -1 : 1);

        if (isset($this->aptitudes[$index], $this->aptitudes[$target])) {
            [$this->aptitudes[$index], $this->aptitudes[$target]] = [$this->aptitudes[$target], $this->aptitudes[$index]];
        }
    }

    /**
     * Put an aptitude of the class back in the list: one archived before, or one just taken off by mistake.
     * It only counts after the list is saved.
     */
    public function restoreAptitude(int $aptitudeId): void
    {
        $aptitude = $this->classroom->aptitudes()->findOrFail($aptitudeId);

        if (count($this->aptitudes) < Aptitude::MAX_PER_CLASSROOM && ! in_array($aptitude->id, $this->listedIds(), true)) {
            $this->aptitudes[] = $this->line($aptitude);
        }
    }

    public function save(SaveAptitudes $saveAptitudes): void
    {
        Gate::authorize('manageTrail', $this->classroom);

        $this->validate([
            'aptitudes' => ['required', 'list', 'max:'.Aptitude::MAX_PER_CLASSROOM],
            'aptitudes.*' => ['array:id,name,description'],
            'aptitudes.*.id' => ['nullable', 'integer'],
            'aptitudes.*.name' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'aptitudes.*.description' => ['nullable', 'string', 'max:300'],
        ], [
            'aptitudes.required' => 'Adicione pelo menos uma aptidão.',
            'aptitudes.list' => 'Revise as aptidões.',
            'aptitudes.*.name.distinct' => 'Cada aptidão precisa de um nome diferente.',
        ], [
            'aptitudes' => 'aptidões',
            'aptitudes.*.name' => 'nome da aptidão',
            'aptitudes.*.description' => 'o que observar',
        ]);

        /** @var User $teacher */
        $teacher = Auth::user();

        $saveAptitudes->handle($teacher, $this->classroom, $this->aptitudes, array_values(array_diff($this->openedIds, $this->listedIds())));

        $this->dispatch('toast', message: 'Aptidões da turma salvas.');
        $this->dispatch('aptitudes-closed');
    }

    public function render(): View
    {
        Gate::authorize('manageTrail', $this->classroom);

        return view('livewire.classrooms.aptitude-editor', [
            'isNew' => $this->classroom->aptitudes()->doesntExist(),
            'assessedIds' => $this->classroom->aptitudes()->whereHas('assessments')->pluck('id')->all(),
            'unlisted' => $this->classroom->aptitudes()->whereNotIn('id', $this->listedIds())->orderBy('name')->get(),
            'max' => Aptitude::MAX_PER_CLASSROOM,
        ]);
    }

    /**
     * @return array{id: int, name: string, description: string}
     */
    private function line(Aptitude $aptitude): array
    {
        return ['id' => $aptitude->id, 'name' => $aptitude->name, 'description' => (string) $aptitude->description];
    }

    /**
     * @return list<int>
     */
    private function listedIds(): array
    {
        return array_values(array_map('intval', array_filter(array_column($this->aptitudes, 'id'))));
    }
}
