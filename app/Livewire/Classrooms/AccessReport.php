<?php

namespace App\Livewire\Classrooms;

use App\Enums\QuizStatus;
use App\Models\Classroom;
use App\Models\User;
use App\Support\ClassroomProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class AccessReport extends Component
{
    use WithPagination;

    private const PERIODS = [
        'hoje' => 'Hoje',
        '7-dias' => '7 dias',
        '30-dias' => '30 dias',
    ];

    #[Locked]
    public Classroom $classroom;

    public bool $onlyMissing = false;

    public string $period = '7-dias';

    public string $studentId = '';

    public function mount(Classroom $classroom): void
    {
        Gate::authorize('oversee', $classroom);

        $this->classroom = $classroom;
    }

    public function updatedOnlyMissing(): void
    {
        $this->resetPage('acessos');
    }

    public function updatedPeriod(): void
    {
        $this->resetPage('atividade');
    }

    public function updatedStudentId(): void
    {
        $this->resetPage('atividade');
    }

    public function render(): View
    {
        Gate::authorize('oversee', $this->classroom);

        $classroomId = $this->classroom->id;
        $roster = ClassroomProgress::students($this->classroom)->orderBy('name')->orderBy('id')->get(['id', 'name', 'last_seen_at']);
        $period = array_key_exists($this->period, self::PERIODS) ? $this->period : '7-dias';
        $studentId = ctype_digit($this->studentId) && $roster->contains('id', (int) $this->studentId) ? (int) $this->studentId : null;
        $onlineSince = now()->subMinutes(ClassroomProgress::ONLINE_MINUTES);

        return view('livewire.classrooms.access-report', [
            'roster' => $roster,
            'online' => $roster->filter(fn (User $student) => $student->last_seen_at?->gte($onlineSince))->values(),
            'seenToday' => $roster->filter(fn (User $student) => $student->last_seen_at?->isToday())->count(),
            'neverSeen' => $roster->whereNull('last_seen_at')->count(),
            'onlineMinutes' => ClassroomProgress::ONLINE_MINUTES,
            'postsCount' => $this->classroom->posts()->count(),
            'quizzesCount' => $this->classroom->quizzes()->where('status', QuizStatus::Published)->count(),
            'students' => ClassroomProgress::students($this->classroom)
                ->withCount([
                    'viewedPosts as seen_posts_count' => fn ($query) => $query->where('posts.classroom_id', $classroomId),
                    'quizAttempts as answered_quizzes_count' => fn ($query) => $query->whereHas('quiz', fn ($quizzes) => $quizzes
                        ->where('classroom_id', $classroomId)->where('status', QuizStatus::Published)),
                ])
                ->when($this->onlyMissing, fn ($query) => $query->whereDoesntHave('viewedPosts', fn ($query) => $query->where('posts.classroom_id', $classroomId)))
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(25, pageName: 'acessos'),
            'periods' => self::PERIODS,
            'activePeriod' => $period,
            'activeStudent' => $studentId,
            'logs' => ClassroomProgress::timeline($this->classroom, $studentId, match ($period) {
                'hoje' => today(),
                '30-dias' => now()->subDays(30),
                default => now()->subDays(7),
            })->paginate(15, pageName: 'atividade'),
        ]);
    }
}
