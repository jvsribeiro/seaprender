<?php

namespace App\Actions\Posts;

use App\Actions\Classrooms\AwardAutomaticPoints;
use App\Models\Classroom;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Points of a mural post that pays the students who react to it and comment on it.
 */
class RewardPostInteraction
{
    public function __construct(private AwardAutomaticPoints $awardAutomaticPoints) {}

    /**
     * Pay the post points once the student has both reacted and commented. Each student is paid once per post.
     *
     * @return int Points credited now, 0 when nothing was due or the student had already been paid.
     */
    public function handle(Post $post, User $student): int
    {
        $classroom = $post->classroom;

        if ($post->interaction_points <= 0 || ! $classroom->isActive() || $classroom->teacher_id === $student->id) {
            return 0;
        }

        $enrolled = $classroom->activeEnrollments()->where('user_id', $student->id)->exists();
        $reacted = DB::table('post_likes')->where('post_id', $post->id)->where('user_id', $student->id)->exists();
        $commented = $post->comments()->where('user_id', $student->id)->exists();

        if (! $enrolled || ! $reacted || ! $commented) {
            return 0;
        }

        return $this->awardAutomaticPoints->grant($classroom, $student->id, $post->interaction_points, self::key($post), "Mural · {$post->title}");
    }

    /**
     * Points the student already received on each of the given posts, keyed by post id.
     *
     * @param  iterable<Post>  $posts
     * @return array<int, int>
     */
    public function receivedOn(Classroom $classroom, User $student, iterable $posts): array
    {
        $posts = collect($posts)->filter(fn (Post $post): bool => $post->interaction_points > 0)->keyBy(fn (Post $post): string => self::key($post));

        return collect($this->awardAutomaticPoints->receivedFor($classroom, $student->id, $posts->keys()->all()))
            ->mapWithKeys(fn (int $amount, string $key): array => [$posts[$key]->id => $amount])->all();
    }

    public static function key(Post $post): string
    {
        return "post_interaction:post:{$post->id}";
    }
}
