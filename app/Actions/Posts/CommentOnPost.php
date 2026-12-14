<?php

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\PostComment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class CommentOnPost
{
    private const MAX_PER_MINUTE = 6;

    public const MAX_PER_POST = 300;

    public const MAX_PER_AUTHOR = 30;

    /**
     * Add a comment from the teacher or an enrolled student. Callers authorize access to the classroom.
     *
     * @throws ValidationException
     */
    public function handle(User $author, Post $post, string $body): PostComment
    {
        $body = trim(preg_replace('/\R{3,}/u', "\n\n", $body) ?? '');
        $key = "post-comment:{$author->id}";

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_MINUTE)) {
            $this->fail('Você comentou muitas vezes seguidas. Aguarde um minuto.');
        }

        return DB::transaction(function () use ($author, $post, $body, $key) {
            $post = Post::query()->lockForUpdate()->findOrFail($post->id);

            if (! $post->classroom->isActive()) {
                $this->fail('Esta turma está pausada. Os comentários voltam quando ela for reativada.');
            }

            $isTeacher = $post->classroom->teacher_id === $author->id;

            if ($post->comments_locked && ! $isTeacher) {
                $this->fail('O professor fechou os comentários desta publicação.');
            }

            if (! $isTeacher && $post->comments()->where('user_id', $author->id)->count() >= self::MAX_PER_AUTHOR) {
                $this->fail('Você já comentou bastante nesta publicação. Continue a conversa com o professor.');
            }

            if (! $isTeacher && $post->comments()->count() >= self::MAX_PER_POST) {
                $this->fail('Esta publicação atingiu o limite de comentários.');
            }

            RateLimiter::hit($key);

            return $post->comments()->create(['user_id' => $author->id, 'body' => $body]);
        });
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['body' => $message]);
    }
}
