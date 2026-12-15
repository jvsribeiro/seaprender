<?php

namespace App\Support;

use App\Enums\ClassroomStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\FormStatus;
use App\Enums\PostType;
use App\Enums\QuizStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\LiveQuiz;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class ClassroomProgress
{
    /**
     * A student counts as online while the last recorded access is this recent.
     */
    public const ONLINE_MINUTES = 5;

    /** @return array{completed: int, total: int} */
    public static function forStudent(User $student): array
    {
        $classrooms = $student->enrolledClassrooms()->where('classrooms.status', ClassroomStatus::Active)->select('classrooms.id');
        $progress = ['completed' => 0, 'total' => 0];

        foreach (self::kinds() as $kind) {
            $counts = self::published($kind)
                ->leftJoin($kind['responses'], fn ($join) => $join
                    ->on("{$kind['responses']}.{$kind['foreign']}", '=', "{$kind['table']}.id")
                    ->where("{$kind['responses']}.user_id", $student->id))
                ->whereIn("{$kind['table']}.classroom_id", $classrooms)
                ->selectRaw("count(*) as total, count({$kind['responses']}.user_id) as completed")->first();

            $progress['completed'] += (int) $counts->completed;
            $progress['total'] += (int) $counts->total;
        }

        return $progress;
    }

    /**
     * Published activities of the classroom, counted by kind.
     *
     * @return array<string, int>
     */
    public static function totals(Classroom $classroom): array
    {
        $totals = [];

        foreach (self::kinds() as $name => $kind) {
            $totals[$name] = self::published($kind)->where("{$kind['table']}.classroom_id", $classroom->id)->count();
        }

        return $totals;
    }

    /**
     * Add one "{kind}_count" column per kind of activity, such as quiz_count and reflection_count.
     *
     * @param  Builder<User>  $learners
     */
    public static function addCounts(Builder $learners, Classroom $classroom): void
    {
        if ($learners->getQuery()->columns === null) {
            $learners->select($learners->getQuery()->from.'.*');
        }

        foreach (self::kinds() as $name => $kind) {
            $learners->addSelect(["{$name}_count" => self::responses($kind, $classroom)
                ->whereColumn("{$kind['responses']}.user_id", 'users.id')->selectRaw('count(*)')]);
        }
    }

    /**
     * What the students wrote in the reflections, also in those that do not count as an activity.
     */
    public static function reflections(Classroom $classroom): QueryBuilder
    {
        return DB::table('post_responses')->join('posts', 'posts.id', '=', 'post_responses.post_id')
            ->where('posts.classroom_id', $classroom->id)->where('posts.type', PostType::Reflection->value);
    }

    /**
     * Students with an active enrollment in the classroom.
     *
     * @return Builder<User>
     */
    public static function students(Classroom $classroom): Builder
    {
        return User::query()->where('role', UserRole::Student)->whereHas('enrollments', fn ($enrollments) => $enrollments
            ->where('classroom_id', $classroom->id)->where('status', EnrollmentStatus::Active));
    }

    /**
     * Everything a student is expected to do in the classroom, newest first.
     *
     * @return Collection<int, array{key: string, kind: string, kindLabel: string, action: string, id: int, title: string, url: string, open: bool, published_at: ?CarbonInterface, due_on: ?CarbonInterface}>
     */
    public static function activities(Classroom $classroom): Collection
    {
        $activities = collect();

        foreach (self::kinds() as $name => $kind) {
            $columns = ["{$kind['table']}.id", "{$kind['table']}.title", "{$kind['published_at']} as published_at"];
            foreach (['closed_at', 'due_on'] as $optional) {
                if ($kind[$optional] !== null) {
                    $columns[] = "{$kind[$optional]} as {$optional}";
                }
            }

            foreach (self::published($kind)->where("{$kind['table']}.classroom_id", $classroom->id)->get($columns) as $row) {
                $activities->push([
                    'key' => "{$name}:{$row->id}",
                    'kind' => $name,
                    'kindLabel' => $kind['label'],
                    'action' => $kind['action'],
                    'id' => (int) $row->id,
                    'title' => $row->title,
                    'url' => $kind['url']($classroom, (int) $row->id),
                    'open' => $classroom->isActive() && ($row->closed_at ?? null) === null,
                    'published_at' => $row->published_at ? Carbon::parse($row->published_at) : null,
                    'due_on' => ($row->due_on ?? null) ? Carbon::parse($row->due_on) : null,
                ]);
            }
        }

        return $activities
            ->sortBy([
                fn (array $first, array $second) => ($second['published_at']?->getTimestamp() ?? 0) <=> ($first['published_at']?->getTimestamp() ?? 0),
                fn (array $first, array $second) => $second['id'] <=> $first['id'],
            ])
            ->values();
    }

    /**
     * What each student already completed, keyed by student id and then by activity key.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, array{at: ?CarbonInterface, detail: ?string}>>
     */
    public static function completions(Classroom $classroom, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $completions = [];

        foreach (self::kinds() as $name => $kind) {
            $rows = self::responses($kind, $classroom)->whereIn("{$kind['responses']}.user_id", $userIds)->get([
                "{$kind['responses']}.user_id",
                "{$kind['responses']}.{$kind['foreign']} as activity_id",
                "{$kind['answered_at']} as answered_at",
                ...$kind['extra'],
            ]);

            foreach ($rows as $row) {
                $completions[(int) $row->user_id]["{$name}:{$row->activity_id}"] = [
                    'at' => $row->answered_at ? Carbon::parse($row->answered_at) : null,
                    'detail' => $kind['detail'] ? $kind['detail']($row) : null,
                ];
            }
        }

        return $completions;
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, list<string>>
     */
    public static function completedKeys(Classroom $classroom, array $userIds): array
    {
        return array_map(array_keys(...), self::completions($classroom, $userIds));
    }

    /**
     * The activities of one student: what is done, what is still open and what closed without an answer.
     *
     * @return array{
     *     total: int,
     *     done: Collection<int, array<string, mixed>>,
     *     pending: Collection<int, array<string, mixed>>,
     *     missed: Collection<int, array<string, mixed>>
     * }
     */
    public static function checklist(Classroom $classroom, int $userId): array
    {
        $activities = self::activities($classroom);
        $completed = self::completions($classroom, [$userId])[$userId] ?? [];
        [$done, $missing] = $activities->partition(fn (array $activity) => isset($completed[$activity['key']]));

        return [
            'total' => $activities->count(),
            'done' => $done->map(fn (array $activity) => [...$activity, ...$completed[$activity['key']]])
                ->sortByDesc(fn (array $activity) => $activity['at']?->getTimestamp() ?? 0)->values(),
            'pending' => $missing->where('open', true)->values(),
            'missed' => $missing->where('open', false)->values(),
        ];
    }

    /**
     * The checklist of every active classroom of the student in one list, for "Atividades feitas" in the sidebar.
     * Each activity also carries the name of its classroom, and the lists count the same activities as forStudent().
     *
     * @return array{
     *     total: int,
     *     done: Collection<int, array<string, mixed>>,
     *     pending: Collection<int, array<string, mixed>>,
     *     missed: Collection<int, array<string, mixed>>
     * }
     */
    public static function checklistForStudent(User $student): array
    {
        $lists = ['total' => 0, 'done' => collect(), 'pending' => collect(), 'missed' => collect()];
        $classrooms = $student->enrolledClassrooms()->where('classrooms.status', ClassroomStatus::Active)->orderBy('classrooms.name')->get();

        foreach ($classrooms as $classroom) {
            $checklist = self::checklist($classroom, $student->id);
            $lists['total'] += $checklist['total'];

            foreach (['done', 'pending', 'missed'] as $group) {
                $lists[$group] = $lists[$group]->concat(
                    $checklist[$group]->map(fn (array $activity): array => [...$activity, 'classroom' => $classroom->name]),
                );
            }
        }

        $newestFirst = fn (string $field): Closure => fn (array $activity): int => $activity[$field]?->getTimestamp() ?? 0;

        return [
            'total' => $lists['total'],
            'done' => $lists['done']->sortByDesc($newestFirst('at'))->values(),
            'pending' => $lists['pending']->sortByDesc($newestFirst('published_at'))->values(),
            'missed' => $lists['missed']->sortByDesc($newestFirst('published_at'))->values(),
        ];
    }

    /**
     * The latest finished live games of one student in the classroom, with the points scored in each.
     *
     * @return Collection<int, stdClass>
     */
    public static function liveGames(Classroom $classroom, int $userId): Collection
    {
        return DB::table('live_quiz_players as players')
            ->join('live_quizzes as rooms', 'rooms.id', '=', 'players.live_quiz_id')
            ->where('players.user_id', $userId)->where('rooms.classroom_id', $classroom->id)
            ->where('rooms.phase', LiveQuiz::FINISHED)
            ->select('rooms.id', 'rooms.title', 'rooms.updated_at')
            ->addSelect(['points' => DB::table('live_quiz_answers')->whereColumn('live_quiz_id', 'rooms.id')
                ->where('user_id', $userId)->selectRaw('coalesce(sum(score), 0)')])
            ->orderByDesc('rooms.updated_at')->orderByDesc('rooms.id')->limit(5)->get();
    }

    public static function pointsBalance(Classroom $classroom, int $userId): int
    {
        return (int) DB::table('classroom_point_entries')
            ->where('classroom_id', $classroom->id)->where('user_id', $userId)->sum('amount');
    }

    /**
     * Where the SenaCoins of a student came from. Activities and games pay on their own, the teacher grants points
     * by hand, and the shop takes points back when the student redeems a prize (and returns them on a refund).
     *
     * @return array{activities: int, teacher: int, shop: int, earned: int, balance: int}
     */
    public static function pointSources(Classroom $classroom, int $userId): array
    {
        $totals = DB::table('classroom_point_entries')
            ->where('classroom_id', $classroom->id)->where('user_id', $userId)
            ->selectRaw('coalesce(sum(case when reward_redemption_id is null and actor_id is null then amount else 0 end), 0) as activities')
            ->selectRaw('coalesce(sum(case when reward_redemption_id is null and actor_id is not null then amount else 0 end), 0) as teacher')
            ->selectRaw('coalesce(sum(case when reward_redemption_id is not null then amount else 0 end), 0) as shop')
            ->selectRaw('coalesce(sum(case when reward_redemption_id is null and amount > 0 then amount else 0 end), 0) as earned')
            ->selectRaw('coalesce(sum(amount), 0) as balance')
            ->first();

        return [
            'activities' => (int) $totals->activities,
            'teacher' => (int) $totals->teacher,
            'shop' => (int) $totals->shop,
            'earned' => (int) $totals->earned,
            'balance' => (int) $totals->balance,
        ];
    }

    /**
     * Every SenaCoins entry of a student in the classroom, newest first, with the name of who gave the points.
     */
    public static function pointHistory(Classroom $classroom, int $userId): QueryBuilder
    {
        return DB::table('classroom_point_entries as entries')
            ->leftJoin('users as actors', 'actors.id', '=', 'entries.actor_id')
            ->where('entries.classroom_id', $classroom->id)
            ->where('entries.user_id', $userId)
            ->orderByDesc('entries.id')
            ->select(['entries.id', 'entries.amount', 'entries.reason', 'entries.created_at', 'entries.actor_id', 'entries.reward_redemption_id', 'actors.name as actor_name']);
    }

    /**
     * How many mural posts of the classroom each student opened.
     *
     * @param  list<int>  $userIds
     * @return array<int, int>
     */
    public static function muralViews(Classroom $classroom, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return DB::table('post_views')->join('posts', 'posts.id', '=', 'post_views.post_id')
            ->where('posts.classroom_id', $classroom->id)->whereIn('post_views.user_id', $userIds)
            ->groupBy('post_views.user_id')->selectRaw('post_views.user_id, count(*) as seen')
            ->pluck('seen', 'user_id')->map(fn ($seen) => (int) $seen)->all();
    }

    /**
     * The last time each student opened the classroom. Visits are recorded at most once per hour.
     *
     * @param  list<int>  $userIds
     * @return array<int, CarbonInterface>
     */
    public static function lastVisits(Classroom $classroom, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return DB::table('audit_logs')->where('classroom_id', $classroom->id)->where('action', 'classroom.viewed')
            ->whereIn('actor_id', $userIds)->groupBy('actor_id')->selectRaw('actor_id, max(created_at) as visited_at')
            ->pluck('visited_at', 'actor_id')->map(fn ($visitedAt) => Carbon::parse($visitedAt))->all();
    }

    /**
     * What the students of the classroom did, newest first: their records in this classroom plus their logins.
     *
     * Only students with an active enrollment are included, and never their activity in other classrooms.
     *
     * @return Builder<AuditLog>
     */
    public static function timeline(Classroom $classroom, ?int $studentId = null, ?CarbonInterface $since = null): Builder
    {
        return AuditLog::query()->with('actor:id,name')
            ->whereIn('actor_id', self::students($classroom)->select('users.id'))
            ->when($studentId !== null, fn (Builder $logs) => $logs->where('actor_id', $studentId))
            ->where(fn (Builder $logs) => $logs->where('classroom_id', $classroom->id)
                ->orWhere(fn (Builder $logins) => $logins->whereNull('classroom_id')->where('action', 'auth.login')))
            ->when($since !== null, fn (Builder $logs) => $logs->where('created_at', '>=', $since))
            ->latest('id');
    }

    /**
     * Every kind of activity a student completes in a classroom.
     *
     * To track a new kind, such as the classroom forms, add one entry here: the table with the activities,
     * the constraint that leaves only the published ones, the table with one row per student who completed
     * it and the link the student follows. Counts, checklists and reports all read this list. An activity
     * announced on the mural stays out when the teacher says that its post does not count.
     *
     * @return array<string, array{
     *     label: string,
     *     action: string,
     *     table: string,
     *     scope: Closure(QueryBuilder): mixed,
     *     published_at: string,
     *     closed_at: ?string,
     *     due_on: ?string,
     *     responses: string,
     *     foreign: string,
     *     answered_at: string,
     *     extra: list<string>,
     *     detail: (Closure(stdClass): ?string)|null,
     *     url: Closure(Classroom, int): string
     * }>
     */
    private static function kinds(): array
    {
        return [
            'quiz' => [
                'label' => 'Quiz',
                'action' => 'Responder quiz',
                'table' => 'quizzes',
                'scope' => fn (QueryBuilder $query) => self::withoutUncounted($query, 'quizzes.id', 'posts.quiz_id')
                    ->where('quizzes.status', QuizStatus::Published->value),
                'published_at' => 'quizzes.published_at',
                'closed_at' => null,
                'due_on' => null,
                'responses' => 'quiz_attempts',
                'foreign' => 'quiz_id',
                'answered_at' => 'quiz_attempts.created_at',
                'extra' => ['quiz_attempts.score', 'quiz_attempts.total'],
                'detail' => fn (stdClass $attempt): string => "{$attempt->score} de {$attempt->total} acertos",
                'url' => fn (Classroom $classroom, int $quizId): string => route('quizzes.show', $quizId),
            ],
            'form' => [
                'label' => 'Formulário',
                'action' => 'Responder formulário',
                'table' => 'forms',
                'scope' => fn (QueryBuilder $query) => self::withoutUncounted($query, 'forms.id', 'posts.form_id')
                    ->whereIn('forms.status', [FormStatus::Published->value, FormStatus::Closed->value]),
                'published_at' => 'forms.published_at',
                'closed_at' => 'forms.closed_at',
                'due_on' => null,
                'responses' => 'form_responses',
                'foreign' => 'form_id',
                'answered_at' => 'form_responses.created_at',
                'extra' => [],
                'detail' => null,
                'url' => fn (Classroom $classroom, int $formId): string => route('forms.show', $formId),
            ],
            'mural' => self::muralKind('Atividade', 'Abrir no mural', ...PostType::writable()),
            'reflection' => self::muralKind('Reflexão', 'Escrever reflexão', PostType::Reflection),
            'poll' => self::muralKind('Votação', 'Votar', PostType::Poll),
            'word_cloud' => self::muralKind('Nuvem de palavras', 'Enviar palavras', PostType::WordCloud),
            'review_cards' => self::muralKind('Cartões de revisão', 'Estudar os cartões', PostType::ReviewCards),
        ];
    }

    /**
     * An activity the student completes on the mural itself: a row in post_responses says that it is done.
     *
     * @return array<string, mixed>
     */
    private static function muralKind(string $label, string $action, PostType ...$types): array
    {
        return [
            'label' => $label,
            'action' => $action,
            'table' => 'posts',
            'scope' => fn (QueryBuilder $query) => $query->whereIn('posts.type', array_column($types, 'value'))->where('posts.counts_as_activity', true),
            'published_at' => 'posts.created_at',
            'closed_at' => 'posts.closed_at',
            'due_on' => 'posts.due_on',
            'responses' => 'post_responses',
            'foreign' => 'post_id',
            'answered_at' => 'post_responses.created_at',
            'extra' => [],
            'detail' => null,
            'url' => fn (Classroom $classroom, int $postId): string => route('classrooms.show', $classroom).'#post-'.$postId,
        ];
    }

    /**
     * Leave out the quizzes or forms whose post the teacher took off the activities.
     */
    private static function withoutUncounted(QueryBuilder $query, string $activity, string $announcedBy): QueryBuilder
    {
        return $query->whereNotExists(fn (QueryBuilder $posts) => $posts->from('posts')
            ->whereColumn($announcedBy, $activity)->where('posts.counts_as_activity', false));
    }

    /**
     * @param  array{table: string, scope: Closure(QueryBuilder): mixed}  $kind
     */
    private static function published(array $kind): QueryBuilder
    {
        $query = DB::table($kind['table']);
        $kind['scope']($query);

        return $query;
    }

    /**
     * Rows of the students who completed activities of one kind in the classroom.
     *
     * @param  array{table: string, scope: Closure(QueryBuilder): mixed, responses: string, foreign: string}  $kind
     */
    private static function responses(array $kind, Classroom $classroom): QueryBuilder
    {
        $query = DB::table($kind['responses'])
            ->join($kind['table'], "{$kind['table']}.id", '=', "{$kind['responses']}.{$kind['foreign']}")
            ->where("{$kind['table']}.classroom_id", $classroom->id);
        $kind['scope']($query);

        return $query;
    }
}
