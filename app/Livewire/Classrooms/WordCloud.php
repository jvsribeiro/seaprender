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
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use stdClass;

/**
 * Word cloud on the mural: each student sends up to three words, and the ones the class repeats get bigger.
 */
class WordCloud extends Component
{
    use ParticipatesInPost;

    public const MAX_WORDS = 3;

    public const MAX_LENGTH = 30;

    private const SIZES = 5;

    private const TONES = 5;

    /** @var list<string> */
    public array $words = [];

    /** The student reopened the fields to change what was sent. */
    public bool $editing = false;

    /** The names start hidden because the teacher may have the mural on the projector. */
    public bool $showAuthors = false;

    public function mount(Post $post): void
    {
        $this->enterPost($post);
        $this->fillWords($this->ownWords() ?? []);
    }

    public function sendWords(RecordAuditLog $recordAuditLog, AwardAutomaticPoints $awardAutomaticPoints): void
    {
        $this->authorizeStudent(PostType::WordCloud);

        $this->validate([
            'words' => ['array', 'max:'.self::MAX_WORDS],
            'words.*' => ['nullable', 'string', 'max:'.self::MAX_LENGTH],
        ], ['words.*.max' => 'Use até :max caracteres em cada palavra.']);

        $words = collect($this->words)->map(fn (?string $word): string => Str::squish((string) $word))
            ->reject(fn (string $word): bool => $word === '')->unique(self::key(...))->values()->all();

        if ($words === []) {
            throw ValidationException::withMessages(['words' => 'Escreva pelo menos uma palavra.']);
        }

        $earned = DB::transaction(function () use ($words, $recordAuditLog, $awardAutomaticPoints): bool {
            $post = $this->lockOpenPost();
            $user = $this->user();
            $isFirst = $this->responses()->where('user_id', $user->id)->doesntExist();

            $this->responses()->upsert([
                'post_id' => $post->id,
                'user_id' => $user->id,
                'words' => json_encode($words),
                'created_at' => now(),
                'updated_at' => now(),
            ], ['post_id', 'user_id'], ['words', 'updated_at']);

            if ($isFirst) {
                $recordAuditLog->handle($user, 'post.words_sent', $post, ['title' => $post->title]);
                $this->dispatch('activities-changed');
            }

            return $awardAutomaticPoints->handle($post->classroom, $user->id, PointRule::WordsSent, "post:{$post->id}", $post->title);
        });

        $this->editing = false;
        $this->fillWords($words);
        $this->dispatch('sfx', sound: 'pop');
        $this->announcePoints($earned);
    }

    public function cancelEditing(): void
    {
        $this->editing = false;
        $this->resetErrorBag();
        $this->fillWords($this->ownWords() ?? []);
    }

    /**
     * Take a word out of the cloud, whoever wrote it. The activity of those students stays done.
     */
    public function removeWord(string $hash, RecordAuditLog $recordAuditLog): void
    {
        Gate::authorize('manage', $this->post->classroom);

        DB::transaction(function () use ($hash, $recordAuditLog) {
            $post = Post::query()->lockForUpdate()->findOrFail($this->post->id);
            $removed = null;

            foreach ($this->responses()->get(['user_id', 'words']) as $response) {
                [$out, $kept] = collect(self::decode($response->words))->partition(fn (string $word): bool => self::hash($word) === $hash);

                if ($out->isNotEmpty()) {
                    $removed ??= $out->first();
                    $this->responses()->where('user_id', $response->user_id)->update(['words' => json_encode($kept->values()->all())]);
                }
            }

            if ($removed !== null) {
                $recordAuditLog->handle($this->user(), 'post.word_removed', $post, ['title' => $post->title, 'word' => $removed]);
            }
        });
    }

    public function render(): View
    {
        $post = $this->post->refresh();
        Gate::authorize('view', $post->classroom);

        $isStudent = $this->user()->isStudent();
        $isOpen = $this->isOpen($post);
        $own = $isStudent ? $this->ownWords() : null;
        $showCloud = ! $isStudent || $own !== null || ! $isOpen;

        return view('livewire.classrooms.word-cloud', [
            'post' => $post,
            'canManage' => Gate::allows('manage', $post->classroom),
            'isOpen' => $isOpen,
            'own' => $own,
            'isWriting' => $isStudent && $isOpen && (! $own || $this->editing),
            'cloud' => $showCloud ? $this->cloud() : null,
            'responseCount' => $showCloud ? $this->responses()->count() : 0,
        ]);
    }

    /**
     * What the class wrote, grouped without case or accents. The alphabetical order keeps each word in its place
     * while the cloud grows on the projector.
     *
     * @return Collection<string, array{word: string, hash: string, count: int, size: int, tone: int, authors: list<string>}>
     */
    private function cloud(): Collection
    {
        $groups = $this->responses()->join('users', 'users.id', '=', 'post_responses.user_id')
            ->orderBy('post_responses.created_at')->orderBy('users.id')->get(['post_responses.words', 'users.name'])
            ->flatMap(fn (stdClass $response): array => array_map(
                fn (string $word): array => ['word' => $word, 'author' => $response->name],
                self::decode($response->words),
            ))
            ->groupBy(fn (array $entry): string => self::key($entry['word']))
            ->sortKeys(SORT_STRING);

        $most = (int) $groups->max(fn (Collection $entries): int => $entries->count());

        return $groups->map(fn (Collection $entries): array => [
            'word' => (string) $entries->countBy('word')->sortDesc()->keys()->first(),
            'hash' => self::hash($entries->first()['word']),
            'count' => $entries->count(),
            'size' => $most > 1 ? 1 + (int) round(($entries->count() - 1) * (self::SIZES - 1) / ($most - 1)) : 2,
            'tone' => crc32(self::key($entries->first()['word'])) % self::TONES + 1,
            'authors' => $entries->pluck('author')->sort()->values()->all(),
        ]);
    }

    /**
     * Words the student sent, or null when there is no answer yet. The list is empty when the teacher removed them all.
     *
     * @return list<string>|null
     */
    private function ownWords(): ?array
    {
        $response = $this->responses()->where('user_id', $this->user()->id)->first(['words']);

        return $response === null ? null : self::decode($response->words);
    }

    /**
     * @param  list<string>  $words
     */
    private function fillWords(array $words): void
    {
        $this->words = array_pad($words, self::MAX_WORDS, '');
    }

    /**
     * @return list<string>
     */
    private static function decode(?string $words): array
    {
        return json_decode($words ?? '[]', true) ?: [];
    }

    /**
     * Two spellings with the same key are the same word in the cloud, such as "Ação!" and "acao".
     */
    private static function key(string $word): string
    {
        $key = trim(Str::lower(Str::ascii($word)), ' .,;:!?');

        return $key === '' ? Str::lower($word) : $key;
    }

    private static function hash(string $word): string
    {
        return md5(self::key($word));
    }
}
