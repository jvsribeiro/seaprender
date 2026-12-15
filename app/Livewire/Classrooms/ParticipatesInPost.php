<?php

namespace App\Livewire\Classrooms;

use App\Actions\RecordAuditLog;
use App\Enums\PostType;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * What the posts that receive answers on the mural have in common: they belong to one classroom, keep one row per
 * student in post_responses and stop taking answers when the teacher closes them or the classroom is archived.
 */
trait ParticipatesInPost
{
    #[Locked]
    public Post $post;

    public function close(RecordAuditLog $recordAuditLog): void
    {
        Gate::authorize('manage', $this->post->classroom);

        DB::transaction(function () use ($recordAuditLog) {
            $post = Post::query()->lockForUpdate()->findOrFail($this->post->id);
            if ($post->closed_at === null) {
                $post->closed_at = now();
                $post->save();
                $recordAuditLog->handle($this->user(), 'post.participation_closed', $post, ['title' => $post->title]);
            }
        });
    }

    private function enterPost(Post $post): void
    {
        Gate::authorize('view', $post->classroom);
        abort_unless($post->type->participation() === $this->getName(), 404);

        $this->post = $post;
    }

    private function authorizeStudent(PostType $type): void
    {
        Gate::authorize('view', $this->post->classroom);
        abort_unless($this->user()->isStudent() && $this->post->type === $type, 403);
    }

    private function lockOpenPost(): Post
    {
        $post = Post::query()->lockForUpdate()->findOrFail($this->post->id);
        if (! $this->isOpen($post)) {
            throw ValidationException::withMessages(['response' => 'Esta participação está encerrada.']);
        }

        return $post;
    }

    private function isOpen(Post $post): bool
    {
        return $post->closed_at === null && $post->classroom->isActive();
    }

    private function responses(): Builder
    {
        return DB::table('post_responses')->where('post_id', $this->post->id);
    }

    /**
     * The corner of the page refreshes the balance at once and plays the coin.
     */
    private function announcePoints(bool $earned): void
    {
        if ($earned) {
            $this->dispatch('points-earned');
            $this->dispatch('sfx', sound: 'coin');
        }
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
