<?php

namespace App\Livewire\Classrooms;

use App\Enums\AptitudeLevel;
use App\Models\Aptitude;
use App\Models\Classroom;
use App\Models\User;
use App\Support\AptitudeTrail;
use App\Support\ClassroomProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The "Trilha" tab. The teacher and the administrator see the map of the class and open the trail of one student;
 * a student goes straight to their own.
 */
class Trail extends Component
{
    use WithPagination;

    private const PER_PAGE = 25;

    private const FILTERS = [
        'todos' => 'Todos',
        'avaliar' => 'Para avaliar',
        'sem-relatorio' => 'Sem relatório final',
        'entregue' => 'Relatório entregue',
    ];

    #[Locked]
    public Classroom $classroom;

    public string $filter = 'todos';

    public string $search = '';

    public bool $editingAptitudes = false;

    /**
     * Id of the student whose trail is open. The teacher may also arrive by a link that carries "aluno".
     */
    #[Url(as: 'aluno', except: '', history: true)]
    public string $student = '';

    public function mount(Classroom $classroom): void
    {
        $this->classroom = $classroom;
    }

    public function updatedFilter(): void
    {
        $this->resetPage('trilha');
    }

    public function updatedSearch(): void
    {
        $this->resetPage('trilha');
    }

    public function showStudent(int $studentId): void
    {
        Gate::authorize('oversee', $this->classroom);

        abort_unless(ClassroomProgress::students($this->classroom)->whereKey($studentId)->exists(), 404);

        $this->student = (string) $studentId;
        $this->dispatch('focus-on', id: 'trilha-do-aluno', scroll: true);
    }

    public function closeStudent(): void
    {
        $this->dispatch('focus-on', id: "aluno-{$this->student}", scroll: true);
        $this->reset('student');
    }

    public function editAptitudes(): void
    {
        Gate::authorize('manageTrail', $this->classroom);

        $this->editingAptitudes = true;
        $this->dispatch('focus-on', id: 'editor-de-aptidoes', scroll: true);
    }

    #[On('aptitudes-closed')]
    public function closeAptitudes(): void
    {
        $this->reset('editingAptitudes');
        $this->dispatch('focus-on', id: 'mudar-aptidoes', scroll: true);
    }

    public function render(): View
    {
        Gate::authorize('viewTrail', [$this->classroom, (int) Auth::id()]);

        if (Gate::denies('oversee', $this->classroom)) {
            return view('livewire.classrooms.trail', ['canOversee' => false, 'selected' => (int) Auth::id()]);
        }

        $selected = ctype_digit($this->student)
            ? ClassroomProgress::students($this->classroom)->whereKey((int) $this->student)->value('id')
            : null;

        return $selected === null
            ? $this->classMap()
            : view('livewire.classrooms.trail', ['canOversee' => true, 'selected' => (int) $selected]);
    }

    private function classMap(): View
    {
        $aptitudes = $this->classroom->aptitudes()->inUse()->get();
        $students = ClassroomProgress::students($this->classroom)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $ids = $students->modelKeys();
        $levels = AptitudeTrail::latestLevels($this->classroom, $ids);
        $dates = AptitudeTrail::latestDates($this->classroom, $ids);
        $delivered = $this->classroom->finalReviews()->whereIn('user_id', $ids)->pluck('user_id')->map(fn (mixed $id): int => (int) $id)->all();
        $stale = today()->subDays(AptitudeTrail::STALE_DAYS);

        $rows = $students->map(fn (User $student): array => [
            'id' => $student->id,
            'name' => $student->name,
            'levels' => $levels[$student->id] ?? [],
            'assessed_on' => $dates[$student->id] ?? null,
            'delivered' => in_array($student->id, $delivered, true),
        ])->map(fn (array $row): array => [
            ...$row,
            'due' => ! $row['delivered'] && ($row['assessed_on'] === null || $row['assessed_on']->lt($stale)),
        ]);

        $filter = array_key_exists($this->filter, self::FILTERS) ? $this->filter : 'todos';
        $term = Str::lower(Str::ascii(trim($this->search)));
        $listed = $rows
            ->filter(fn (array $row): bool => match ($filter) {
                'avaliar' => $row['due'],
                'sem-relatorio' => ! $row['delivered'],
                'entregue' => $row['delivered'],
                default => true,
            })
            ->filter(fn (array $row): bool => $term === '' || str_contains(Str::lower(Str::ascii($row['name'])), $term))
            ->values();
        $page = max(1, (int) $this->getPage('trilha'));

        return view('livewire.classrooms.trail', [
            'canOversee' => true,
            'canManage' => Gate::allows('manageTrail', $this->classroom),
            'selected' => null,
            'aptitudes' => $aptitudes,
            'summary' => [
                'students' => $rows->count(),
                'assessed' => count($dates),
                'due' => $rows->where('due', true)->count(),
                'delivered' => count($delivered),
            ],
            'spread' => $this->spread($aptitudes, $rows),
            'filters' => self::FILTERS,
            'activeFilter' => $filter,
            'rows' => new LengthAwarePaginator($listed->forPage($page, self::PER_PAGE)->values(), $listed->count(), self::PER_PAGE, $page, ['pageName' => 'trilha']),
        ]);
    }

    /**
     * How many students are at each level of each aptitude. Those never seen in it are counted apart.
     *
     * @param  Collection<int, Aptitude>  $aptitudes
     * @param  Collection<int, array{levels: array<int, AptitudeLevel>}>  $rows
     * @return list<array{name: string, counts: array<int, int>, seen: int, unseen: int}>
     */
    private function spread(Collection $aptitudes, Collection $rows): array
    {
        return $aptitudes->map(function (Aptitude $aptitude) use ($rows): array {
            $counts = array_fill_keys(array_column(AptitudeLevel::cases(), 'value'), 0);

            foreach ($rows as $row) {
                if (isset($row['levels'][$aptitude->id])) {
                    $counts[$row['levels'][$aptitude->id]->value]++;
                }
            }

            return [
                'name' => $aptitude->name,
                'counts' => $counts,
                'seen' => array_sum($counts),
                'unseen' => $rows->count() - array_sum($counts),
            ];
        })->values()->all();
    }
}
