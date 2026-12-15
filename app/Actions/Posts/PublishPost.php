<?php

namespace App\Actions\Posts;

use App\Actions\RecordAuditLog;
use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\Post;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class PublishPost
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Publish on the mural. Without "counts_as_activity", the type of the post decides whether it counts as an activity.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    public function handle(User $author, Classroom $classroom, array $attributes, ?UploadedFile $attachment = null): Post
    {
        if (! $classroom->isActive()) {
            throw ValidationException::withMessages(['classroom' => 'Reative a turma para publicar.']);
        }

        $attributes['counts_as_activity'] ??= $attributes['type']->countsAsActivityByDefault();

        $key = array_intersect_key($attributes, array_flip(['tool_key', 'live_quiz_id']));
        if ($key !== []) {
            return DB::transaction(function () use ($author, $classroom, $attributes, $key) {
                $post = $classroom->posts()->firstOrCreate($key, [...$attributes, 'author_id' => $author->id]);
                if ($post->wasRecentlyCreated) {
                    $this->recordAuditLog->handle($author, 'post.published', $post, ['title' => $post->title]);
                    $this->tellStudents($post);
                }

                return $post;
            });
        }

        if ($attachment) {
            $attributes['file_path'] = $attachment->store("classrooms/{$classroom->id}", 'local');
            $attributes['file_name'] = basename($attachment->getClientOriginalName());
        }

        $post = $classroom->posts()->create([...$attributes, 'author_id' => $author->id]);

        $this->recordAuditLog->handle($author, 'post.published', $post, ['title' => $post->title]);
        $this->tellStudents($post);

        return $post;
    }

    /**
     * A line in the bell of every student enrolled in the class.
     */
    private function tellStudents(Post $post): void
    {
        $students = User::query()->where('role', UserRole::Student)
            ->whereIn('id', $post->classroom->activeEnrollments()->select('user_id'))->get();

        Notification::send($students, ClassroomNotice::activityPublished($post));
    }
}
