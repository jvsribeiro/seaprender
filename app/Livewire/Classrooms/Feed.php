<?php

namespace App\Livewire\Classrooms;

use App\Actions\Posts\PublishPost;
use App\Actions\Posts\RemovePost;
use App\Actions\RecordAuditLog;
use App\Contracts\LessonAssistant;
use App\Enums\PostType;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FormResponse;
use App\Models\Post;
use App\Models\User;
use App\Support\Ai\AssistantException;
use App\Support\Ai\AssistantQuota;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Feed extends Component
{
    use WithFileUploads, WithPagination;

    #[Locked]
    public Classroom $classroom;

    public bool $composing = false;

    public string $type = 'announcement';

    public string $title = '';

    public string $body = '';

    /** Draft as it was before the AI rewrote it, kept so the teacher can undo. */
    public ?string $bodyBeforeAi = null;

    public string $url = '';

    public string $dueOn = '';

    public string $subjectId = '';

    /** @var UploadedFile|null */
    public $attachment = null;

    public string $newSubject = '';

    public int $filterSubject = 0;

    public function mount(Classroom $classroom): void
    {
        Gate::authorize('view', $classroom);

        $this->classroom = $classroom;
    }

    public function updatedFilterSubject(): void
    {
        $this->resetPage('mural');
    }

    public function publish(PublishPost $publishPost): void
    {
        Gate::authorize('manage', $this->classroom);

        $this->validate([
            'type' => ['required', Rule::in(array_column(PostType::writable(), 'value'))],
            'title' => ['required', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:5000'],
            'url' => ['nullable', 'required_if:type,link', 'url:http,https', 'max:2048'],
            'dueOn' => ['nullable', 'date'],
            'subjectId' => ['nullable', Rule::exists('subjects', 'id')->where('classroom_id', $this->classroom->id)],
            'attachment' => [
                Rule::requiredIf($this->type === PostType::Slide->value && $this->url === ''),
                'nullable',
                'file',
                'mimes:pdf,ppt,pptx,doc,docx,xls,xlsx,txt,png,jpg,jpeg,zip',
                'max:12288',
            ],
        ], [
            'attachment.required' => 'Envie um arquivo ou informe um link.',
        ], [
            'title' => 'título',
            'body' => 'texto',
            'url' => 'link',
            'dueOn' => 'entrega',
            'subjectId' => 'matéria',
            'attachment' => 'arquivo',
        ]);

        $publishPost->handle($this->user(), $this->classroom, [
            'type' => PostType::from($this->type),
            'title' => $this->title,
            'body' => $this->body ?: null,
            'url' => $this->url ?: null,
            'due_on' => $this->dueOn ?: null,
            'subject_id' => $this->subjectId ?: null,
        ], $this->attachment);

        $this->reset('composing', 'type', 'title', 'body', 'bodyBeforeAi', 'url', 'dueOn', 'subjectId', 'attachment');
        $this->resetPage('mural');
        $this->dispatch('toast', message: 'Publicado no mural.');
    }

    public function removePost(int $postId, RemovePost $removePost): void
    {
        Gate::authorize('manage', $this->classroom);

        $post = $this->classroom->posts()->findOrFail($postId);

        if ($post->form_id !== null) {
            $this->dispatch('toast', message: 'Encerre ou exclua o formulário na aba Formulários.');

            return;
        }

        $removePost->handle($this->user(), $post);

        $this->dispatch('toast', message: 'Publicação removida.');
    }

    /**
     * Rewrite the draft with AI. The result only replaces the text in the composer: publishing stays a teacher's click.
     */
    public function enrichWithAi(LessonAssistant $assistant, RecordAuditLog $recordAuditLog): void
    {
        Gate::authorize('manage', $this->classroom);

        abort_unless($assistant->isAvailable(), 404);

        $this->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:5000'],
        ], [], ['title' => 'título', 'body' => 'texto']);

        if (trim($this->title.$this->body) === '') {
            $this->addError('body', 'Escreva um título ou um rascunho para a IA melhorar.');

            return;
        }

        try {
            AssistantQuota::spend($this->user());
            set_time_limit(120);

            $enriched = $assistant->enrich($this->title, $this->body);
        } catch (AssistantException $exception) {
            $this->addError('body', $exception->getMessage());

            return;
        }

        $recordAuditLog->handle($this->user(), 'classroom.ai_used', $this->classroom, ['kind' => 'texto do mural']);

        $this->bodyBeforeAi = $this->body;
        $this->body = $enriched;
        $this->dispatch('toast', message: 'Texto melhorado. Revise antes de publicar.');
    }

    public function undoEnrich(): void
    {
        Gate::authorize('manage', $this->classroom);

        if ($this->bodyBeforeAi !== null) {
            $this->body = $this->bodyBeforeAi;
            $this->bodyBeforeAi = null;
        }
    }

    /**
     * Leave, change or take back a reaction. Each member keeps one reaction per post.
     */
    public function react(int $postId, string $reaction): void
    {
        Gate::authorize('view', $this->classroom);

        abort_unless(array_key_exists($reaction, Post::REACTIONS), 422);

        $post = $this->classroom->posts()->findOrFail($postId);
        $own = DB::table('post_likes')->where('post_id', $post->id)->where('user_id', $this->user()->id);

        if ($own->value('reaction') === $reaction) {
            $own->delete();

            return;
        }

        DB::table('post_likes')->upsert(
            [['post_id' => $post->id, 'user_id' => $this->user()->id, 'reaction' => $reaction, 'created_at' => now()]],
            ['post_id', 'user_id'],
            ['reaction'],
        );
    }

    /**
     * Pinned posts stay at the top of the mural. The limit keeps the top short.
     */
    public function togglePin(int $postId): void
    {
        Gate::authorize('manage', $this->classroom);

        $post = $this->classroom->posts()->findOrFail($postId);

        if ($post->pinned_at === null && $this->classroom->posts()->whereNotNull('pinned_at')->count() >= Post::MAX_PINNED) {
            $this->dispatch('toast', message: 'Só dá para fixar '.Post::MAX_PINNED.' publicações. Desafixe uma antes.');

            return;
        }

        $post->pinned_at = $post->pinned_at === null ? now() : null;
        $post->save();
    }

    public function addSubject(): void
    {
        Gate::authorize('manage', $this->classroom);

        $this->validate([
            'newSubject' => [
                'required',
                'string',
                'max:80',
                Rule::unique('subjects', 'name')->where('classroom_id', $this->classroom->id),
            ],
        ], [
            'newSubject.unique' => 'Esta matéria já existe na turma.',
        ], ['newSubject' => 'matéria']);

        $this->classroom->subjects()->create(['name' => $this->newSubject]);

        $this->reset('newSubject');
    }

    public function removeSubject(int $subjectId): void
    {
        Gate::authorize('manage', $this->classroom);

        $this->classroom->subjects()->findOrFail($subjectId)->delete();

        if ($this->filterSubject === $subjectId) {
            $this->filterSubject = 0;
        }
    }

    public function render(LessonAssistant $assistant): View
    {
        Gate::authorize('view', $this->classroom);

        $user = $this->user();
        $canManage = Gate::allows('manage', $this->classroom);

        $posts = $this->classroom->posts()
            ->with(['author:id,name', 'subject:id,name', 'liveQuiz:id,phase,game_settings', ...($canManage ? ['viewers:id', 'likers:id,name'] : [])])
            ->when($this->filterSubject > 0, fn ($query) => $query->where('subject_id', $this->filterSubject))
            ->orderByRaw('pinned_at is null')
            ->orderByDesc('pinned_at')
            ->latest('id')
            ->paginate(10, pageName: 'mural');

        $postIds = $posts->getCollection()->modelKeys();
        $reactions = DB::table('post_likes')->whereIn('post_id', $postIds);

        if ($user->isStudent()) {
            DB::table('post_views')->insertOrIgnore(
                $posts->getCollection()
                    ->map(fn (Post $post) => ['post_id' => $post->id, 'user_id' => $user->id, 'viewed_at' => now()])
                    ->all(),
            );
        }

        return view('livewire.classrooms.feed', [
            'canManage' => $canManage,
            'posts' => $posts,
            'reactions' => Post::REACTIONS,
            'reactionTotals' => (clone $reactions)->select('post_id', 'reaction')->selectRaw('count(*) as total')
                ->groupBy('post_id', 'reaction')->get()->groupBy('post_id')
                ->map(fn ($rows) => $rows->pluck('total', 'reaction')),
            'ownReactions' => $reactions->where('user_id', $user->id)->pluck('reaction', 'post_id'),
            'answeredForms' => $canManage ? [] : FormResponse::query()
                ->where('user_id', $user->id)
                ->whereIn('form_id', $posts->getCollection()->pluck('form_id')->filter())
                ->pluck('form_id')->flip()->all(),
            'aiAvailable' => $canManage && $assistant->isAvailable(),
            'postTypes' => PostType::writable(),
            'subjects' => $this->classroom->subjects()->orderBy('name')->get(),
            'students' => $canManage
                ? $this->classroom->activeEnrollments()->with('user:id,name')->get()->map(fn (Enrollment $enrollment) => $enrollment->user)
                : collect(),
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
