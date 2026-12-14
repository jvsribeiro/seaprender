<?php

namespace App\Livewire\Admin;

use App\Enums\ClassroomStatus;
use App\Models\Classroom;
use App\Models\User;
use App\Support\ParticipationReport;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Participação')]
class Participation extends Component
{
    /** Students in each list: the ones who take part the most and the ones who take part the least. */
    private const LIST_SIZE = 10;

    #[Url(as: 'turma', except: '')]
    public string $classroomId = '';

    #[Url(as: 'area', except: '')]
    public string $area = '';

    public function render(): View
    {
        Gate::authorize('administer');

        $classrooms = Classroom::query()->where('status', ClassroomStatus::Active)
            ->with('teacher:id,name,teaching_area')->orderBy('name')->get();
        $selected = $classrooms
            ->when($this->classroomId !== '', fn ($classrooms) => $classrooms->where('id', (int) $this->classroomId))
            ->when($this->area !== '', fn ($classrooms) => $classrooms->where('teacher.teaching_area', $this->area))
            ->values();

        $report = ParticipationReport::for($selected);
        $rated = $report['students']->whereNotNull('rate');
        $ranking = ParticipationReport::ranking($report['students']);
        // Each half of the ranking feeds one list, so with few students nobody shows up in both.
        $top = min(self::LIST_SIZE, intdiv($ranking->count() + 1, 2));
        $awaySince = now()->subDays(ParticipationReport::AWAY_DAYS);

        return view('livewire.admin.participation', [
            'classrooms' => $classrooms,
            'areas' => $classrooms->pluck('teacher.teaching_area')->filter()->unique()->sort()->values(),
            'studentsCount' => $report['students']->unique('student.id')->count(),
            'averageRate' => $rated->isEmpty() ? null : (int) round($rated->avg('rate')),
            'awayCount' => $report['students']->pluck('student')->unique('id')
                ->filter(fn (User $student): bool => ParticipationReport::isAway($student->last_seen_at, $awaySince))->count(),
            'idleCount' => $rated->groupBy('student.id')->filter(fn ($rows): bool => $rows->sum('done') === 0)->count(),
            'most' => $ranking->take($top),
            'least' => $ranking->reverse()->take(min(self::LIST_SIZE, $ranking->count() - $top))->values(),
            'summaries' => $report['classrooms'],
            'awayDays' => ParticipationReport::AWAY_DAYS,
        ]);
    }
}
