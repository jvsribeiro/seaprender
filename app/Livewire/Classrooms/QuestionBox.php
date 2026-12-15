<?php

namespace App\Livewire\Classrooms;

use App\Actions\RecordAuditLog;
use App\Enums\PostType;
use App\Models\Post;
use App\Models\PostQuestion;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Question box on the mural. Classmates read the questions without names, so shy students ask too, and they vote
 * for the questions they share. The teacher answers the most voted first.
 */
class QuestionBox extends Component
{
    use ParticipatesInPost;

    public const MAX_LENGTH = 300;

    public const MAX_OPEN_PER_STUDENT = 5;

    private const MAX_LISTED = 100;

    public string $question = '';

    /** Question the teacher is answering now. */
    #[Locked]
    public ?int $answeringId = null;

    public string $answer = '';

    /** The names start hidden because the teacher may have the mural on the projector. */
    public bool $showNames = false;

    public bool $showAnswered = false;

    public function mount(Post $post): void
    {
        $this->enterPost($post);
    }

    public function ask(RecordAuditLog $recordAuditLog): void
    {
        $this->authorizeStudent(PostType::QuestionBox);

        $this->question = Str::squish($this->question);
        $this->validate(['question' => ['required', 'string', 'max:'.self::MAX_LENGTH]], ['question.required' => 'Escreva a sua dúvida.'], ['question' => 'dúvida']);

        DB::transaction(function () use ($recordAuditLog) {
            $post = $this->lockOpenPost();

            if ($post->questions()->whereNull('answered_at')->where('user_id', $this->user()->id)->count() >= self::MAX_OPEN_PER_STUDENT) {
                throw ValidationException::withMessages(['question' => 'Você já tem '.self::MAX_OPEN_PER_STUDENT.' dúvidas esperando resposta. Espere o professor responder ou apague uma delas.']);
            }

            $post->questions()->create(['user_id' => $this->user()->id, 'body' => $this->question]);
            $recordAuditLog->handle($this->user(), 'post.question_sent', $post, ['title' => $post->title]);
        });

        $this->reset('question');
        $this->dispatch('sfx', sound: 'pop');
        $this->dispatch('toast', message: 'Dúvida enviada.');
    }

    /**
     * "I have this question too": a second click takes the vote back.
     */
    public function toggleVote(int $questionId): void
    {
        $this->authorizeStudent(PostType::QuestionBox);

        DB::transaction(fn () => $this->lockOpenPost()->questions()->whereNull('answered_at')
            ->where('user_id', '!=', $this->user()->id)->find($questionId)?->voters()->toggle($this->user()->id));
    }

    /**
     * Open the answer field, with the answer the question had before it was reopened.
     */
    public function startAnswer(int $questionId): void
    {
        $question = $this->questionForTeacher($questionId);

        $this->answeringId = $question?->id;
        $this->answer = (string) $question?->answer;
        $this->resetErrorBag('answer');
    }

    public function cancelAnswer(): void
    {
        $this->reset('answeringId', 'answer');
        $this->resetErrorBag('answer');
    }

    /**
     * Mark the question as answered. The text is optional, because most questions are answered out loud in class.
     */
    public function saveAnswer(RecordAuditLog $recordAuditLog): void
    {
        $this->authorizeActiveClass();
        $this->validate(['answer' => ['nullable', 'string', 'max:1000']], [], ['answer' => 'resposta']);

        $question = $this->questionForTeacher((int) $this->answeringId);

        if ($question !== null && $question->answered_at === null) {
            DB::transaction(function () use ($question, $recordAuditLog) {
                $question->update(['answer' => trim($this->answer) ?: null, 'answered_at' => now()]);
                $recordAuditLog->handle($this->user(), 'post.question_answered', $this->post, ['title' => $this->post->title, 'question' => $question->body]);
                $this->tellWhoAsked($question);
            });

            $this->dispatch('toast', message: 'Dúvida respondida. Quem perguntou foi avisado.');
        }

        $this->cancelAnswer();
    }

    public function reopen(int $questionId): void
    {
        $this->authorizeActiveClass();
        $this->questionForTeacher($questionId)?->update(['answered_at' => null]);
    }

    /**
     * The teacher removes any question. A student only takes back a question of their own that has no answer yet.
     */
    public function remove(int $questionId, RecordAuditLog $recordAuditLog): void
    {
        Gate::authorize('view', $this->post->classroom);

        $canManage = Gate::allows('manage', $this->post->classroom);
        $question = $this->post->questions()->find($questionId);

        if ($question === null || (! $canManage && $question->answered_at !== null)) {
            return;
        }

        abort_unless($canManage || $question->user_id === $this->user()->id, 403);

        if ($canManage) {
            $recordAuditLog->handle($this->user(), 'post.question_removed', $this->post, [
                'title' => $this->post->title,
                'student' => $question->user->name,
                'question' => $question->body,
            ]);
        }

        $question->delete();

        if ($this->answeringId === $questionId) {
            $this->cancelAnswer();
        }
    }

    public function render(): View
    {
        $post = $this->post->refresh();
        Gate::authorize('view', $post->classroom);

        $canManage = Gate::allows('manage', $post->classroom);
        $canSeeNames = $canManage && $this->showNames;

        return view('livewire.classrooms.question-box', [
            'post' => $post,
            'canManage' => $canManage,
            'canSeeNames' => $canSeeNames,
            'isOpen' => $this->isOpen($post),
            'isStudent' => $this->user()->isStudent(),
            'userId' => $this->user()->id,
            'waiting' => $this->list($post->questions()->whereNull('answered_at')->orderByDesc('voters_count')->orderBy('id'), $canSeeNames),
            'waitingCount' => $post->questions()->whereNull('answered_at')->count(),
            'answered' => $this->showAnswered
                ? $this->list($post->questions()->whereNotNull('answered_at')->orderByDesc('answered_at')->orderByDesc('id'), $canSeeNames)
                : null,
            'answeredCount' => $post->questions()->whereNotNull('answered_at')->count(),
        ]);
    }

    /**
     * The author is loaded only when the teacher asked for the names.
     *
     * @param  HasMany<PostQuestion, Post>  $questions
     * @return Collection<int, PostQuestion>
     */
    private function list(HasMany $questions, bool $withNames): Collection
    {
        return $questions->withCount('voters')
            ->withExists(['voters as is_voted' => fn ($voters) => $voters->whereKey($this->user()->id)])
            ->when($withNames, fn ($query) => $query->with('user:id,name'))
            ->limit(self::MAX_LISTED)->get();
    }

    /**
     * A line in the bell of the student who asked and of those who had the same question, while they are in the class.
     */
    private function tellWhoAsked(PostQuestion $question): void
    {
        $students = User::query()
            ->whereKey([$question->user_id, ...$question->voters()->pluck('users.id')])
            ->whereIn('id', $this->post->classroom->activeEnrollments()->select('user_id'))->get();

        Notification::send($students, ClassroomNotice::questionAnswered($this->post));
    }

    private function questionForTeacher(int $questionId): ?PostQuestion
    {
        Gate::authorize('manage', $this->post->classroom);

        return $this->post->questions()->find($questionId);
    }

    private function authorizeActiveClass(): void
    {
        Gate::authorize('manage', $this->post->classroom);

        if (! $this->post->classroom->refresh()->isActive()) {
            throw ValidationException::withMessages(['response' => 'Reative a turma para responder às dúvidas.']);
        }
    }
}
