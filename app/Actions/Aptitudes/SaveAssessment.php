<?php

namespace App\Actions\Aptitudes;

use App\Actions\RecordAuditLog;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use App\Support\ClassroomProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveAssessment
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Add a stop to the trail of a student, or correct one. An aptitude without a level was not seen on that day.
     *
     * The student hears about a new assessment and confirms that they read it. A correction asks for the confirmation again.
     *
     * @param  array{title: string, assessed_on: string, comment: ?string, next_step: ?string}  $attributes
     * @param  array<int, int>  $levels  Level of each aptitude seen, keyed by aptitude id.
     *
     * @throws ValidationException
     */
    public function handle(User $teacher, Classroom $classroom, int $studentId, ?Assessment $assessment, array $attributes, array $levels): Assessment
    {
        Gate::forUser($teacher)->authorize('manageTrail', $classroom);

        return DB::transaction(function () use ($teacher, $classroom, $studentId, $assessment, $attributes, $levels) {
            $classroom = Classroom::query()->lockForUpdate()->findOrFail($classroom->id);

            if (! $classroom->isActive()) {
                throw ValidationException::withMessages(['levels' => 'Reative a turma para avaliar.']);
            }

            $student = ClassroomProgress::students($classroom)->findOrFail($studentId);

            if ($classroom->finalReviews()->where('user_id', $student->id)->exists()) {
                throw ValidationException::withMessages(['levels' => "O relatório final de {$student->name} já foi entregue. Reabra a trilha para mudar as avaliações."]);
            }

            if ($assessment) {
                $assessment = $classroom->assessments()->where('user_id', $student->id)->findOrFail($assessment->id);
            } else {
                $assessment = $classroom->assessments()->make(['author_id' => $teacher->id]);
                $assessment->user_id = $student->id;
            }

            $before = $assessment->aptitudes()->pluck('aptitude_assessment.level', 'aptitudes.id')->all();

            // A correction keeps the aptitudes it already had, even those archived since.
            $allowed = [...$classroom->aptitudes()->inUse()->pluck('id'), ...array_keys($before)];
            $levels = array_intersect_key($levels, array_flip($allowed));

            if ($levels === []) {
                throw ValidationException::withMessages(['levels' => 'Marque o nível de pelo menos uma aptidão.']);
            }

            $assessment->fill([
                'title' => $attributes['title'],
                'assessed_on' => $attributes['assessed_on'],
                'comment' => $attributes['comment'] ?: null,
                'next_step' => $attributes['next_step'] ?: null,
            ]);

            // Whoever read the earlier version has not read this one.
            if ($assessment->isDirty() || $before != $levels) {
                $assessment->acknowledged_at = null;
            }

            $isNew = ! $assessment->exists;
            $assessment->save();
            $assessment->aptitudes()->sync(array_map(fn (int $level): array => ['level' => $level], $levels));

            $this->recordAuditLog->handle($teacher, $isNew ? 'trail.assessed' : 'trail.assessment_updated', $classroom, [
                'title' => $assessment->title,
                'student' => $student->name,
            ]);

            if ($isNew) {
                $student->notify(ClassroomNotice::aptitudesAssessed($assessment));
            }

            return $assessment;
        });
    }
}
