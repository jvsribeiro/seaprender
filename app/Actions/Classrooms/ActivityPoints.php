<?php

namespace App\Actions\Classrooms;

use App\Actions\RecordAuditLog;
use App\Enums\PointRule;
use App\Enums\PointTiming;
use App\Models\Classroom;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Points of quizzes and forms: how much each one is worth and when students receive them.
 *
 * Every credit goes through AwardAutomaticPoints with one key per activity and student, so a student is
 * never paid twice for the same activity, whether the points came on submission or from the teacher.
 */
class ActivityPoints
{
    public function __construct(private AwardAutomaticPoints $awardAutomaticPoints, private RecordAuditLog $recordAuditLog) {}

    /**
     * Save how much a quiz or a form is worth and when its points reach the students.
     *
     * The value can change after students answered: those already paid keep what they received.
     *
     * @throws ValidationException
     */
    public function configure(User $actor, Quiz|Form $activity, int $points, PointTiming $timing): void
    {
        $classroom = $activity->classroom;
        Gate::forUser($actor)->authorize('manage', $classroom);
        $this->ensureActive($classroom);

        $points = max(0, min(PointRule::MAX_POINTS, $points));
        $activity->points = $points;
        $activity->points_timing = $timing;

        if (! $activity->isDirty()) {
            return;
        }

        $activity->save();
        $this->recordAuditLog->handle($actor, 'points.configured', $classroom, [
            'title' => $activity->title,
            'points' => $points,
            'reason' => $timing->label(),
        ]);
    }

    /**
     * Credit a quiz attempt right away, unless the teacher releases the points of this quiz later.
     */
    public function afterQuizAttempt(Quiz $quiz, QuizAttempt $attempt): int
    {
        return $quiz->points_timing === PointTiming::Instant ? $this->creditQuiz($quiz, $attempt) : 0;
    }

    /**
     * Credit a form response right away, unless the teacher gives the points of this form later.
     */
    public function afterFormResponse(Form $form, FormResponse $response): int
    {
        return $form->points_timing === PointTiming::Instant
            ? $this->awardAutomaticPoints->grant($form->classroom, $response->user_id, $form->pointValue(), $this->formKey($form), 'Formulário · '.$form->title)
            : 0;
    }

    /**
     * Give the quiz points to every enrolled student who answered and has not received them yet.
     *
     * @return int How many students received points now.
     *
     * @throws ValidationException
     */
    public function releaseQuiz(User $actor, Quiz $quiz): int
    {
        Gate::forUser($actor)->authorize('manage', $quiz->classroom);
        $this->ensureActive($quiz->classroom);

        return DB::transaction(function () use ($actor, $quiz) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            $enrolled = $quiz->classroom->activeEnrollments()->pluck('user_id')->flip();
            $paid = 0;

            foreach ($quiz->attempts()->get() as $attempt) {
                if ($enrolled->has($attempt->user_id) && $this->creditQuiz($quiz, $attempt) > 0) {
                    $paid++;
                }
            }

            if ($paid > 0) {
                $this->recordAuditLog->handle($actor, 'points.released', $quiz->classroom, ['title' => $quiz->title, 'student' => $paid === 1 ? '1 aluno' : "{$paid} alunos"]);
            }

            return $paid;
        });
    }

    /**
     * Give the points of a form to students who answered it. The teacher may choose a different amount for each call.
     *
     * @param  list<int>  $studentIds
     * @return int How many students received points now.
     *
     * @throws ValidationException
     */
    public function releaseForm(User $actor, Form $form, array $studentIds, int $points): int
    {
        Gate::forUser($actor)->authorize('manage', $form->classroom);
        $this->ensureActive($form->classroom);

        if ($points < 1 || $points > PointRule::MAX_POINTS) {
            throw ValidationException::withMessages(['points' => 'Use de 1 a '.PointRule::MAX_POINTS.' SenaCoins.']);
        }

        return DB::transaction(function () use ($actor, $form, $studentIds, $points) {
            $form = Form::query()->lockForUpdate()->findOrFail($form->id);
            $answered = $form->responses()->whereIn('user_id', $studentIds)
                ->whereIn('user_id', $form->classroom->activeEnrollments()->select('user_id'))
                ->pluck('user_id');
            $paid = 0;

            foreach ($answered as $studentId) {
                if ($this->awardAutomaticPoints->grant($form->classroom, $studentId, $points, $this->formKey($form), 'Formulário · '.$form->title) > 0) {
                    $paid++;
                }
            }

            if ($paid > 0) {
                $this->recordAuditLog->handle($actor, 'points.released', $form->classroom, [
                    'title' => $form->title,
                    'student' => $paid === 1 ? '1 aluno' : "{$paid} alunos",
                    'points' => $points,
                ]);
            }

            return $paid;
        });
    }

    /**
     * Points each of the given students already received for the quiz.
     *
     * @param  iterable<int>  $studentIds
     * @return array<int, int>
     */
    public function paidQuiz(Quiz $quiz, iterable $studentIds): array
    {
        return $this->awardAutomaticPoints->receivedBy($quiz->classroom, $this->quizKey($quiz), $studentIds);
    }

    /**
     * Points each of the given students already received for the form.
     *
     * @param  iterable<int>  $studentIds
     * @return array<int, int>
     */
    public function paidForm(Form $form, iterable $studentIds): array
    {
        return $this->awardAutomaticPoints->receivedBy($form->classroom, $this->formKey($form), $studentIds);
    }

    private function creditQuiz(Quiz $quiz, QuizAttempt $attempt): int
    {
        return $this->awardAutomaticPoints->grant(
            $quiz->classroom,
            $attempt->user_id,
            $quiz->pointsFor($attempt->score, $attempt->total),
            $this->quizKey($quiz),
            "Quiz · {$quiz->title} · {$attempt->score} de {$attempt->total} acertos",
        );
    }

    private function quizKey(Quiz $quiz): string
    {
        return AwardAutomaticPoints::key(PointRule::QuizCompleted, "quiz:{$quiz->id}");
    }

    private function formKey(Form $form): string
    {
        return AwardAutomaticPoints::key(PointRule::FormSubmitted, "form:{$form->id}");
    }

    /**
     * @throws ValidationException
     */
    private function ensureActive(Classroom $classroom): void
    {
        if (! $classroom->isActive()) {
            throw ValidationException::withMessages(['points' => 'A turma está encerrada. Reabra a turma para mexer nos SenaCoins.']);
        }
    }
}
