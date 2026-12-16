<?php

namespace App\Livewire\Classrooms;

use App\Models\Classroom;
use App\Models\User;
use App\Support\ClassroomProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Progress extends Component
{
    use WithPagination;

    private const PER_PAGE = 25;

    private const FILTERS = [
        'todos' => 'Todos',
        'pendentes' => 'Com pendências',
        'em-dia' => 'Em dia',
        'sem-acesso' => 'Sem acesso',
    ];

    #[Locked]
    public Classroom $classroom;

    public string $filter = 'todos';

    public string $search = '';

    /**
     * Id of the student whose detail is open. The teacher may also arrive by a link that carries "aluno".
     */
    #[Url(as: 'aluno', except: '', history: true)]
    public string $student = '';

    public function mount(Classroom $classroom): void
    {
        $this->classroom = $classroom;
    }

    public function updatedFilter(): void
    {
        $this->resetPage('progresso');
    }

    public function updatedSearch(): void
    {
        $this->resetPage('progresso');
    }

    public function showStudent(int $studentId): void
    {
        Gate::authorize('oversee', $this->classroom);

        abort_unless(ClassroomProgress::students($this->classroom)->whereKey($studentId)->exists(), 404);

        $this->student = (string) $studentId;
        $this->dispatch('focus-on', id: 'desempenho-do-aluno', scroll: true);
    }

    public function closeStudent(): void
    {
        $this->dispatch('focus-on', id: "aluno-{$this->student}", scroll: true);
        $this->reset('student');
    }

    public function render(): View
    {
        Gate::authorize('view', $this->classroom);

        return Gate::allows('oversee', $this->classroom) ? $this->classOverview() : $this->ownProgress();
    }

    private function classOverview(): View
    {
        $selected = ctype_digit($this->student)
            ? ClassroomProgress::students($this->classroom)->whereKey((int) $this->student)->value('id')
            : null;

        if ($selected !== null) {
            return view('livewire.classrooms.progress', ['canManage' => true, 'selected' => (int) $selected]);
        }

        $students = ClassroomProgress::students($this->classroom)->orderBy('name')->orderBy('id')->get(['id', 'name', 'last_seen_at']);
        $ids = $students->modelKeys();
        $total = ClassroomProgress::activities($this->classroom)->count();
        $completions = ClassroomProgress::completions($this->classroom, $ids);
        $views = ClassroomProgress::muralViews($this->classroom, $ids);
        $visits = ClassroomProgress::lastVisits($this->classroom, $ids);

        $rows = $students->map(function (User $student) use ($total, $completions, $views, $visits) {
            $done = min($total, count($completions[$student->id] ?? []));

            return [
                'id' => $student->id,
                'name' => $student->name,
                'last_seen_at' => $student->last_seen_at,
                'visited_at' => $visits[$student->id] ?? null,
                'done' => $done,
                'opened' => isset($visits[$student->id]) || ($views[$student->id] ?? 0) > 0 || $done > 0,
                'status' => match (true) {
                    $total === 0 => 'none',
                    $done === $total => 'done',
                    $done === 0 => 'idle',
                    default => 'pending',
                },
            ];
        });

        $filter = array_key_exists($this->filter, self::FILTERS) ? $this->filter : 'todos';
        $term = Str::lower(Str::ascii(trim($this->search)));
        $listed = $rows
            ->filter(fn (array $row) => match ($filter) {
                'pendentes' => in_array($row['status'], ['pending', 'idle'], true),
                'em-dia' => $row['status'] === 'done',
                'sem-acesso' => ! $row['opened'],
                default => true,
            })
            ->filter(fn (array $row) => $term === '' || str_contains(Str::lower(Str::ascii($row['name'])), $term))
            ->values();
        $page = max(1, (int) $this->getPage('progresso'));

        return view('livewire.classrooms.progress', [
            'canManage' => true,
            'total' => $total,
            'summary' => [
                'students' => $rows->count(),
                'average' => $total > 0 && $rows->isNotEmpty() ? (int) round($rows->avg('done') / $total * 100) : 0,
                'pending' => $rows->whereIn('status', ['pending', 'idle'])->count(),
                'unopened' => $rows->where('opened', false)->count(),
            ],
            'filters' => self::FILTERS,
            'activeFilter' => $filter,
            'rows' => new LengthAwarePaginator($listed->forPage($page, self::PER_PAGE)->values(), $listed->count(), self::PER_PAGE, $page, ['pageName' => 'progresso']),
            'selected' => null,
        ]);
    }

    private function ownProgress(): View
    {
        /** @var User $user */
        $user = Auth::user();

        return view('livewire.classrooms.progress', [
            'canManage' => false,
            'checklist' => ClassroomProgress::checklist($this->classroom, $user->id),
            'muralSeen' => ClassroomProgress::muralViews($this->classroom, [$user->id])[$user->id] ?? 0,
            'muralTotal' => $this->classroom->posts()->count(),
            'balance' => ClassroomProgress::pointsBalance($this->classroom, $user->id),
            'notes' => ClassroomProgress::reflections($this->classroom)->where('post_responses.user_id', $user->id)
                ->orderByDesc('post_responses.updated_at')->orderByDesc('posts.id')
                ->paginate(10, ['posts.id', 'posts.title', 'post_responses.summary'], 'resumos'),
            'games' => ClassroomProgress::liveGames($this->classroom, $user->id),
        ]);
    }
}
