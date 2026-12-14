<?php

namespace App\Actions\Posts;

use App\Actions\RecordAuditLog;
use App\Models\PostComment;
use App\Models\User;
use Illuminate\Support\Str;

class RemoveComment
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Remove a comment. When the teacher moderates someone else's comment, the audit trail keeps what was removed.
     * Callers make sure the actor is the comment's author or the classroom teacher.
     */
    public function handle(User $actor, PostComment $comment): void
    {
        if ($comment->user_id !== $actor->id) {
            $this->recordAuditLog->handle($actor, 'post.comment_removed', $comment->post, [
                'title' => $comment->post->title,
                'student' => $comment->user?->name,
                'comment' => Str::limit($comment->body, 200),
            ]);
        }

        $comment->delete();
    }
}
