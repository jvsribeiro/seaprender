<?php

namespace App\Livewire\Classrooms;

use App\Actions\Posts\PublishPost;
use App\Actions\Posts\RemovePost;
use App\Actions\Posts\RewardPostInteraction;
use App\Actions\RecordAuditLog;
use App\Enums\PointRule;
use App\Enums\PostType;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FormResponse;
use App\Models\Post;
use App\Models\User;
use App\Support\Ai\AssistantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Feed extends Component
{
    use DraftsPostsWithAi, WithFileUploads, WithPagination;

    public const MAX_ATTACHMENT_KILOBYTES = 12288;

    private const PER_PAGE = 10;

    #[Locked]
    public Classroom $classroom;

    public bool $composing = false;

    public string $type = 'announcement';

    public string $title = '';

    public string $body = '';

    public string $url = '';

    public string $dueOn = '';

    /** Whether the students have to do something with the post: it then enters their progress. */
    public bool $countsAsActivity = false;

    /** The teacher already answered the question above, so changing the type does not answer it again. */
    public bool $choseActivity = false;

    public string $subjectId = '';

    /** Whether students who react to the post and comment on it earn points. */
    public bool $rewardInteraction = false;

    public string $interactionPoints = '1';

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

    public function updatedType(): void
    {
        if (! $this->choseActivity) {
            $this->countsAsActivity = PostType::tryFrom($this->type)?->countsAsActivityByDefault() ?? false;
        }
    }

    public function updatedCountsAsActivity(): void
    {
        $this->choseActivity = true;
    }

    public function compose(bool $withAi = false): void
    {
        Gate::authorize('manage', $this->classroom);

        $this->composing = true;
        $this->aiFromFile = $withAi;
    }

    public function composeTip(): void
    {
        $this->compose();
        $this->type = PostType::Tip->value;
        $this->updatedType();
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
                $this->attachmentTypeRule(),
                'max:'.self::MAX_ATTACHMENT_KILOBYTES,
            ],
            ...($this->rewardInteraction ? ['interactionPoints' => ['required', 'integer', 'between:1,'.PointRule::MAX_POINTS]] : []),
        ], [
            'attachment.required' => 'Envie um arquivo ou informe um link.',
            'attachment.mimetypes' => 'Esse arquivo não parece ser do Word, do PowerPoint ou do Excel.',
        ], [
            'title' => 'título',
            'body' => 'texto',
            'url' => 'link',
            'dueOn' => 'entrega',
            'subjectId' => 'matéria',
            'attachment' => 'arquivo',
            'interactionPoints' => 'SenaCoins',
        ]);

        $post = $publishPost->handle($this->user(), $this->classroom, [
            'type' => PostType::from($this->type),
            'title' => $this->title,
            'body' => $this->body ?: null,
            'url' => $this->url ?: null,
            'due_on' => $this->asksDueDate() && $this->dueOn !== '' ? $this->dueOn : null,
            'counts_as_activity' => $this->countsAsActivity,
            'subject_id' => $this->subjectId ?: null,
            'interaction_points' => $this->rewardInteraction ? (int) $this->interactionPoints : 0,
        ], $this->attachment);

        $this->removeTipFile();
        $this->reset('composing', 'type', 'title', 'body', 'bodyBeforeAi', 'titleBeforeAi', 'aiFromFile', 'aiPostPrompt', 'tipSubject', 'url', 'dueOn', 'countsAsActivity', 'choseActivity', 'subjectId', 'attachment', 'rewardInteraction', 'interactionPoints');
        $this->resetPage('mural');
        $this->dispatch('toast', message: 'Publicado no mural.', link: $post->shareUrl());
    }

    /**
     * Word, PowerPoint and Excel files from before 2007 share one container, and the server often recognizes only
     * the container. The extension says which program it is, and the content only has to be one of those.
     */
    private function attachmentTypeRule(): string
    {
        $isOldOffice = in_array(Str::lower((string) $this->attachment?->getClientOriginalExtension()), ['doc', 'ppt', 'xls'], true);

        return $isOldOffice
            ? 'mimetypes:application/msword,application/vnd.ms-powerpoint,application/vnd.ms-excel,application/vnd.ms-office,application/CDFV2,application/x-ole-storage'
            : 'mimes:pdf,pptx,docx,xlsx,txt,png,jpg,jpeg,zip';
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
     * Start or stop counting a post as an activity. What the students already did stays saved, so counting
     * it again brings their progress back.
     */
    public function toggleActivity(int $postId, RecordAuditLog $recordAuditLog): void
    {
        Gate::authorize('manage', $this->classroom);

        $post = $this->classroom->posts()->findOrFail($postId);
        abort_unless($post->type->canCountAsActivity(), 422);

        $post->counts_as_activity = ! $post->counts_as_activity;
        $post->save();

        $recordAuditLog->handle($this->user(), $post->counts_as_activity ? 'post.activity_on' : 'post.activity_off', $post, ['title' => $post->title]);
        $this->dispatch('toast', message: $post->counts_as_activity ? 'Esta publicação agora conta como atividade.' : 'Esta publicação não conta mais como atividade.');
    }

    /**
     * The student says that an activity without questions, such as a reading, is done.
     */
    public function markDone(int $postId, RecordAuditLog $recordAuditLog): void
    {
        $post = $this->activityOfStudent($postId);

        $marked = DB::table('post_responses')->insertOrIgnore([
            'post_id' => $post->id,
            'user_id' => $this->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($marked > 0) {
            $recordAuditLog->handle($this->user(), 'post.activity_done', $post, ['title' => $post->title]);
            $this->dispatch('sfx', sound: 'pop');
            $this->dispatch('activities-changed');
        }
    }

    public function undoDone(int $postId, RecordAuditLog $recordAuditLog): void
    {
        $post = $this->activityOfStudent($postId);

        if (DB::table('post_responses')->where('post_id', $post->id)->where('user_id', $this->user()->id)->delete() > 0) {
            $recordAuditLog->handle($this->user(), 'post.activity_undone', $post, ['title' => $post->title]);
            $this->dispatch('activities-changed');
        }
    }

    /**
     * Turn to the page of the mural with the post a link points to: an older activity is not on the first one.
     */
    public function openPost(int $postId): void
    {
        Gate::authorize('view', $this->classroom);

        $position = $this->muralOrder($this->classroom->posts())->pluck('id')->search($postId);

        if ($position === false) {
            $this->dispatch('toast', message: 'Esta publicação não está mais no mural.');

            return;
        }

        $this->reset('filterSubject');
        $this->setPage(intdiv($position, self::PER_PAGE) + 1, 'mural');
    }

    /**
     * Leave, change or take back a reaction. Each member keeps one reaction per post.
     */
    public function react(int $postId, string $reaction, RewardPostInteraction $rewardPostInteraction): void
    {
        Gate::authorize('view', $this->classroom);

        abort_unless(array_key_exists($reaction, Post::REACTIONS), 422);

        if (! $this->classroom->isActive()) {
            $this->dispatch('toast', message: 'A turma foi encerrada: dá para ver tudo, mas não reagir.');

            return;
        }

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

        $earned = $rewardPostInteraction->handle($post, $this->user());
        if ($earned > 0) {
            $this->dispatch('points-earned');
            $this->dispatch('sfx', sound: 'coin');
            $this->dispatch('toast', message: "Você ganhou {$earned} ".($earned === 1 ? 'SenaCoin' : 'SenaCoins').' por curtir e comentar.');
        }
    }

    /**
     * Points earned in a comment change the badge of the post.
     */
    #[On('points-earned')]
    #[On('points-arrived')]
    public function refreshRewards(): void {}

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

    public function render(AssistantAccess $access, RewardPostInteraction $rewardPostInteraction): View
    {
        Gate::authorize('view', $this->classroom);

        $user = $this->user();
        $canManage = Gate::allows('manage', $this->classroom);

        $posts = $this->classroom->posts()
            ->with(['author:id,name', 'subject:id,name', 'liveQuiz:id,phase,game_settings', ...($canManage ? ['viewers:id', 'likers:id,name'] : [])])
            ->when($this->filterSubject > 0, fn ($query) => $query->where('subject_id', $this->filterSubject))
            ->tap($this->muralOrder(...))
            ->paginate(self::PER_PAGE, pageName: 'mural');

        $postIds = $posts->getCollection()->modelKeys();
        $reactions = DB::table('post_likes')->whereIn('post_id', $postIds);
        $checkedOff = DB::table('post_responses')
            ->whereIn('post_id', $posts->getCollection()->filter(fn (Post $post): bool => $post->isCheckedOffByStudent())->modelKeys());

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
            'isStudent' => $user->isStudent(),
            'asksDueDate' => $this->asksDueDate(),
            'doneBy' => $canManage ? $checkedOff->get(['post_id', 'user_id'])->groupBy('post_id')->map->pluck('user_id') : collect(),
            'doneAt' => $user->isStudent() ? $checkedOff->where('user_id', $user->id)->pluck('created_at', 'post_id')->map(fn (string $at) => Carbon::parse($at)) : collect(),
            'rewardedPosts' => $user->isStudent() ? $rewardPostInteraction->receivedOn($this->classroom, $user, $posts->getCollection()) : [],
            'aiAvailable' => $canManage && $access->allows($user),
            'postTypes' => PostType::writable(),
            'subjects' => $this->classroom->subjects()->orderBy('name')->get(),
            'students' => $canManage
                ? $this->classroom->activeEnrollments()->with('user:id,name')->get()->map(fn (Enrollment $enrollment) => $enrollment->user)
                : collect(),
        ]);
    }

    /**
     * Pinned posts first, then the newest ones.
     *
     * @param  Builder<Post>|HasMany<Post, Classroom>  $posts
     * @return Builder<Post>|HasMany<Post, Classroom>
     */
    private function muralOrder(Builder|HasMany $posts): Builder|HasMany
    {
        return $posts->orderByRaw('pinned_at is null')->orderByDesc('pinned_at')->latest('id');
    }

    /**
     * An activity or an exercise may have a delivery date even when it does not count.
     */
    private function asksDueDate(): bool
    {
        return $this->countsAsActivity || in_array($this->type, [PostType::Activity->value, PostType::Exercise->value], true);
    }

    /**
     * @throws ValidationException
     */
    private function activityOfStudent(int $postId): Post
    {
        Gate::authorize('view', $this->classroom);
        abort_unless($this->user()->isStudent(), 403);

        $post = $this->classroom->posts()->findOrFail($postId);
        abort_unless($post->isCheckedOffByStudent(), 422);

        if (! $this->classroom->refresh()->isActive()) {
            throw ValidationException::withMessages(['classroom' => 'A turma foi encerrada: dá para ver tudo, mas não marcar atividades.']);
        }

        return $post;
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
