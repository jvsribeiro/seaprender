<?php

namespace App\Livewire\Classrooms;

use App\Actions\Posts\CommentOnPost;
use App\Actions\Posts\RemoveComment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Comments extends Component
{
    private const PREVIEW = 2;

    private const EXPANDED = 100;

    #[Locked]
    public Post $post;

    public string $body = '';

    public bool $expanded = false;

    public function mount(Post $post): void
    {
        Gate::authorize('view', $post->classroom);

        $this->post = $post;
    }

    public function comment(CommentOnPost $commentOnPost): void
    {
        Gate::authorize('view', $this->post->classroom);

        $this->body = trim($this->body);
        $this->validate(['body' => ['required', 'string', 'max:1000']], [], ['body' => 'comentário']);

        $commentOnPost->handle($this->user(), $this->post, $this->body);

        $this->reset('body');
        $this->expanded = true;
    }

    public function remove(int $commentId, RemoveComment $removeComment): void
    {
        Gate::authorize('view', $this->post->classroom);

        $comment = $this->post->comments()->findOrFail($commentId);

        abort_unless($comment->user_id === $this->user()->id || Gate::allows('manage', $this->post->classroom), 403);

        $removeComment->handle($this->user(), $comment);
    }

    public function toggleLock(): void
    {
        Gate::authorize('manage', $this->post->classroom);

        $this->post->comments_locked = ! $this->post->comments_locked;
        $this->post->save();
    }

    public function render(): View
    {
        $post = $this->post->refresh();
        Gate::authorize('view', $post->classroom);

        $canManage = Gate::allows('manage', $post->classroom);
        $total = $post->comments()->count();

        return view('livewire.classrooms.comments', [
            'post' => $post,
            'canManage' => $canManage,
            'canComment' => $post->classroom->isActive() && (! $post->comments_locked || $canManage),
            'total' => $total,
            'hidden' => $this->expanded ? max(0, $total - self::EXPANDED) : max(0, $total - self::PREVIEW),
            'comments' => $post->comments()->with('user:id,name')
                ->latest('id')->limit($this->expanded ? self::EXPANDED : self::PREVIEW)->get()->reverse()->values(),
            'teacherId' => $post->classroom->teacher_id,
            'userId' => $this->user()->id,
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
