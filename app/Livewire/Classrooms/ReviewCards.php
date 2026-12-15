<?php

namespace App\Livewire\Classrooms;

use App\Actions\Classrooms\AwardAutomaticPoints;
use App\Actions\RecordAuditLog;
use App\Enums\PointRule;
use App\Enums\PostType;
use App\Models\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use stdClass;

/**
 * Review cards on the mural. The student turns each card in the browser and says what is still not clear. The
 * answer only reaches the server when the whole deck was seen.
 */
class ReviewCards extends Component
{
    use ParticipatesInPost;

    private const HARDEST = 3;

    /** The names start hidden because the teacher may have the mural on the projector. */
    public bool $showStudents = false;

    public function mount(Post $post): void
    {
        $this->enterPost($post);
    }

    /**
     * Record a round through the whole deck. A new round replaces the last one.
     *
     * @param  array<int, mixed>  $missed  Positions of the cards the student wants to see again.
     */
    public function finish(array $missed, RecordAuditLog $recordAuditLog, AwardAutomaticPoints $awardAutomaticPoints): void
    {
        $this->authorizeStudent(PostType::ReviewCards);

        $earned = DB::transaction(function () use ($missed, $recordAuditLog, $awardAutomaticPoints): bool {
            $post = $this->lockOpenPost();
            $user = $this->user();
            $isFirst = $this->responses()->where('user_id', $user->id)->doesntExist();
            $missed = array_values(array_intersect(array_keys($post->cards ?? []), array_filter($missed, is_int(...))));

            $this->responses()->upsert([
                'post_id' => $post->id,
                'user_id' => $user->id,
                'missed_cards' => json_encode($missed),
                'created_at' => now(),
                'updated_at' => now(),
            ], ['post_id', 'user_id'], ['missed_cards', 'updated_at']);

            if ($isFirst) {
                $recordAuditLog->handle($user, 'post.cards_reviewed', $post, ['title' => $post->title]);
                $this->dispatch('activities-changed');
            }

            return $awardAutomaticPoints->handle($post->classroom, $user->id, PointRule::CardsReviewed, "post:{$post->id}", $post->title);
        });

        $this->announcePoints($earned);
    }

    public function render(): View
    {
        $post = $this->post->refresh();
        Gate::authorize('view', $post->classroom);

        $canManage = Gate::allows('manage', $post->classroom);
        $isStudent = $this->user()->isStudent();
        $own = $isStudent ? $this->responses()->where('user_id', $this->user()->id)->first(['missed_cards']) : null;
        $rounds = $canManage ? $this->rounds() : collect();

        return view('livewire.classrooms.review-cards', [
            'post' => $post,
            'canManage' => $canManage,
            'isRecorded' => $isStudent && $this->isOpen($post),
            'ownMissed' => $own === null ? null : count(self::decode($own->missed_cards)),
            'rounds' => $rounds,
            'hardest' => $rounds->flatMap(fn (array $round): array => $round['missed'])->countBy()
                ->sortDesc()->take(self::HARDEST)
                ->map(fn (int $students, int $position): array => ['front' => $post->cards[$position]['front'], 'students' => $students]),
        ]);
    }

    /**
     * The last round of each student through the whole deck, in alphabetical order.
     *
     * @return Collection<int, array{userId: int, name: string, missed: list<int>}>
     */
    private function rounds(): Collection
    {
        return $this->responses()->join('users', 'users.id', '=', 'post_responses.user_id')
            ->orderBy('users.name')->orderBy('users.id')->get(['users.id', 'users.name', 'post_responses.missed_cards'])
            ->map(fn (stdClass $response): array => [
                'userId' => (int) $response->id,
                'name' => $response->name,
                'missed' => self::decode($response->missed_cards),
            ]);
    }

    /**
     * @return list<int>
     */
    private static function decode(?string $missed): array
    {
        return json_decode($missed ?? '[]', true) ?: [];
    }
}
