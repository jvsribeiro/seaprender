<?php

namespace App\Livewire\Classrooms;

use App\Actions\Classrooms\ManageRewards;
use App\Actions\Posts\PublishPost;
use App\Actions\Quizzes\RunLiveQuiz;
use App\Actions\RecordAuditLog;
use App\Enums\EnrollmentStatus;
use App\Enums\PostType;
use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\LiveQuiz;
use App\Models\User;
use App\Support\ClassroomDisplayName;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Tools extends Component
{
    /**
     * Polls the teacher starts with one click. The fields stay editable before publishing.
     *
     * @var list<array{label: string, question: string, options: list<string>}>
     */
    public const POLL_TEMPLATES = [
        ['label' => 'Entenderam?', 'question' => 'Entenderam o conteúdo?', 'options' => ['Sim', 'Mais ou menos', 'Ainda não']],
        ['label' => 'Ritmo da aula', 'question' => 'Como está o ritmo da aula?', 'options' => ['Rápido demais', 'No ponto', 'Devagar demais']],
        ['label' => 'Prontos?', 'question' => 'Prontos para começar a atividade?', 'options' => ['Sim', 'Quase', 'Preciso de ajuda']],
        ['label' => 'Verdadeiro ou falso', 'question' => 'A afirmação do quadro é verdadeira ou falsa?', 'options' => ['Verdadeira', 'Falsa']],
    ];

    /**
     * @var list<array{label: string, title: string, instructions: string}>
     */
    public const REFLECTION_TEMPLATES = [
        ['label' => 'Aula de hoje', 'title' => 'Como foi a aula de hoje?', 'instructions' => 'Conte o que você aprendeu, o que ficou confuso e o que podemos melhorar na próxima aula.'],
        ['label' => 'O que ficou', 'title' => 'O que ficou da aula de hoje?', 'instructions' => 'Escreva com as suas palavras, como se explicasse para um colega que faltou.'],
        ['label' => 'Fim de projeto', 'title' => 'O que você leva deste projeto?', 'instructions' => 'Pense no que deu certo, no que foi difícil e no que faria diferente.'],
    ];

    /**
     * @var list<array{label: string, question: string}>
     */
    public const CLOUD_TEMPLATES = [
        ['label' => 'Antes da aula', 'question' => 'O que vem à sua cabeça quando você pensa no tema de hoje?'],
        ['label' => 'O que ficou', 'question' => 'Quais palavras resumem a aula de hoje?'],
        ['label' => 'Como você está', 'question' => 'Como você está chegando hoje? Responda em uma palavra.'],
    ];

    /**
     * @var list<array{label: string, title: string, instructions: string}>
     */
    public const BOX_TEMPLATES = [
        ['label' => 'Aula de hoje', 'title' => 'Dúvidas da aula de hoje', 'instructions' => 'Escreva o que não ficou claro. Toda pergunta ajuda alguém.'],
        ['label' => 'Antes da prova', 'title' => 'Dúvidas para a prova', 'instructions' => 'Mande o que você quer revisar antes da prova.'],
        ['label' => 'Projeto', 'title' => 'Dúvidas do projeto', 'instructions' => 'Conte onde você travou e o que já tentou.'],
    ];

    /**
     * Tiles of the launcher, in the order a lesson usually needs them.
     * The key is the hash that opens the tool and the view is its panel under tools/.
     *
     * @var list<array{key: string, view: string, name: string, hint: string, icon: string}>
     */
    private const TILES = [
        ['key' => 'roleta', 'view' => 'student-wheel', 'name' => 'Roleta de alunos', 'hint' => 'Sorteia quem responde, sem repetir.', 'icon' => 'wheel'],
        ['key' => 'roleta-livre', 'view' => 'free-wheel', 'name' => 'Roleta livre', 'hint' => 'Gira temas, desafios ou prêmios.', 'icon' => 'chest'],
        ['key' => 'cronometro', 'view' => 'timer', 'name' => 'Cronômetro', 'hint' => 'Marca o tempo de uma atividade.', 'icon' => 'clock'],
        ['key' => 'dado', 'view' => 'dice', 'name' => 'Dado', 'hint' => 'Rola um dado de 4 a 20 lados.', 'icon' => 'die'],
        ['key' => 'placar', 'view' => 'scoreboard', 'name' => 'Placar de equipes', 'hint' => 'Conta os pontos de 2 a 6 equipes.', 'icon' => 'podium'],
        ['key' => 'grupos', 'view' => 'groups', 'name' => 'Formar grupos', 'hint' => 'Divide a turma em grupos aleatórios.', 'icon' => 'users'],
        ['key' => 'votacao', 'view' => 'poll', 'name' => 'Votação rápida', 'hint' => 'Pergunta à turma e mostra os votos.', 'icon' => 'check'],
        ['key' => 'nuvem', 'view' => 'word-cloud', 'name' => 'Nuvem de palavras', 'hint' => 'Junta as palavras da turma em uma nuvem.', 'icon' => 'words'],
        ['key' => 'duvidas', 'view' => 'question-box', 'name' => 'Caixa de dúvidas', 'hint' => 'Recebe perguntas sem mostrar nomes.', 'icon' => 'question'],
        ['key' => 'cartoes', 'view' => 'review-cards', 'name' => 'Cartões de revisão', 'hint' => 'Frente e verso para o aluno estudar.', 'icon' => 'cards'],
        ['key' => 'reflexao', 'view' => 'reflection', 'name' => 'Reflexão', 'hint' => 'Recolhe o que cada aluno aprendeu.', 'icon' => 'scroll'],
        ['key' => 'quiz-ao-vivo', 'view' => 'live-quiz', 'name' => 'Quiz ao vivo', 'hint' => 'Abre uma sala para jogar um quiz.', 'icon' => 'trophy'],
    ];

    #[Locked]
    public Classroom $classroom;

    #[Locked]
    public array $drawnIds = [];

    #[Locked]
    public ?int $drawnId = null;

    #[Locked]
    public ?string $drawnName = null;

    #[Locked]
    public array $groups = [];

    #[Locked]
    public ?string $drawKey = null;

    #[Locked]
    public ?string $groupsKey = null;

    #[Locked]
    public ?int $drawPostId = null;

    #[Locked]
    public ?int $groupsPostId = null;

    #[Locked]
    public string $awardOperationId = '';

    /** @var list<int> Presets already granted to the student drawn last. */
    #[Locked]
    public array $awardedPresets = [];

    public string $quizId = '';

    public string $seconds = '30';

    public string $reflectionTitle = '';

    public string $reflectionInstructions = '';

    public bool $reflectionCounts = true;

    public string $pollQuestion = '';

    public string $pollOptions = '';

    public bool $pollCounts = true;

    public string $cloudQuestion = '';

    public bool $cloudCounts = true;

    public string $boxTitle = '';

    public string $boxInstructions = '';

    public string $groupCount = '2';

    public function mount(Classroom $classroom): void
    {
        Gate::authorize('manage', $classroom);

        $this->classroom = $classroom;
        $this->awardOperationId = (string) Str::uuid();
    }

    public function openQuiz(RunLiveQuiz $runner): void
    {
        $this->authorizeActiveClass();

        $data = $this->validate([
            'quizId' => ['required', 'integer', 'min:1'],
            'seconds' => ['required', 'integer', 'between:10,120'],
        ], [], ['quizId' => 'quiz', 'seconds' => 'tempo por pergunta']);

        $room = $runner->open($this->user(), $this->classroom, (int) $data['quizId'], (int) $data['seconds']);

        $this->redirect(route('quizzes.live', $room), navigate: true);
    }

    public function publishReflection(PublishPost $publishPost): void
    {
        $this->authorizeActiveClass();

        $data = $this->validate([
            'reflectionTitle' => ['required', 'string', 'max:160'],
            'reflectionInstructions' => ['nullable', 'string', 'max:500'],
        ], [], ['reflectionTitle' => 'título', 'reflectionInstructions' => 'orientação']);

        $publishPost->handle($this->user(), $this->classroom, [
            'type' => PostType::Reflection,
            'title' => $data['reflectionTitle'],
            'body' => $data['reflectionInstructions'] ?: null,
            'counts_as_activity' => $this->reflectionCounts,
        ]);

        $this->dispatch('toast', message: 'Reflexão publicada no mural.');
        $this->redirect(route('classrooms.show', $this->classroom), navigate: true);
    }

    public function publishPoll(PublishPost $publishPost): void
    {
        $this->authorizeActiveClass();

        $data = $this->validate([
            'pollQuestion' => ['required', 'string', 'max:160'],
            'pollOptions' => ['required', 'string', 'max:800'],
        ], [], ['pollQuestion' => 'pergunta', 'pollOptions' => 'alternativas']);

        $options = collect(preg_split('/\R/u', $data['pollOptions']))
            ->map(fn (string $option) => trim($option))->filter(fn (string $option) => $option !== '')->values();

        if ($options->count() < 2 || $options->count() > 6
            || $options->unique(fn (string $option) => mb_strtolower($option))->count() !== $options->count()
            || $options->contains(fn (string $option) => mb_strlen($option) > 120)) {
            throw ValidationException::withMessages(['pollOptions' => 'Informe de 2 a 6 alternativas diferentes, uma por linha, com até 120 caracteres cada.']);
        }

        $publishPost->handle($this->user(), $this->classroom, [
            'type' => PostType::Poll,
            'title' => $data['pollQuestion'],
            'poll_options' => $options->all(),
            'counts_as_activity' => $this->pollCounts,
        ]);

        $this->dispatch('toast', message: 'Votação publicada no mural.');
        $this->redirect(route('classrooms.show', $this->classroom), navigate: true);
    }

    public function publishWordCloud(PublishPost $publishPost): void
    {
        $this->authorizeActiveClass();

        $data = $this->validate(['cloudQuestion' => ['required', 'string', 'max:160']], [], ['cloudQuestion' => 'pergunta']);

        $publishPost->handle($this->user(), $this->classroom, [
            'type' => PostType::WordCloud,
            'title' => $data['cloudQuestion'],
            'counts_as_activity' => $this->cloudCounts,
        ]);

        $this->dispatch('toast', message: 'Nuvem publicada no mural.');
        $this->redirect(route('classrooms.show', $this->classroom), navigate: true);
    }

    public function publishQuestionBox(PublishPost $publishPost): void
    {
        $this->authorizeActiveClass();

        $data = $this->validate([
            'boxTitle' => ['required', 'string', 'max:160'],
            'boxInstructions' => ['nullable', 'string', 'max:500'],
        ], [], ['boxTitle' => 'título', 'boxInstructions' => 'orientação']);

        $publishPost->handle($this->user(), $this->classroom, [
            'type' => PostType::QuestionBox,
            'title' => $data['boxTitle'],
            'body' => $data['boxInstructions'] ?: null,
        ]);

        $this->dispatch('toast', message: 'Caixa de dúvidas publicada no mural.');
        $this->redirect(route('classrooms.show', $this->classroom), navigate: true);
    }

    /**
     * Draw on the server, so the wheel in the browser only animates a choice it cannot influence.
     *
     * @return int The drawn student, for the wheel to find the slice where it stops.
     */
    public function drawStudent(RecordAuditLog $recordAuditLog): int
    {
        $this->authorizeActiveClass();

        $student = $this->students()->whereNotIn('id', $this->drawnIds)->inRandomOrder()->first(['id', 'name']);
        if ($student === null) {
            throw ValidationException::withMessages(['draw' => 'Não há alunos disponíveis neste ciclo de sorteios.']);
        }

        $this->drawnIds[] = $student->id;
        $this->drawnId = $student->id;
        $this->drawnName = $student->name;
        $this->drawKey = (string) Str::uuid();
        $this->drawPostId = null;
        $this->awardedPresets = [];
        $this->awardOperationId = (string) Str::uuid();
        $recordAuditLog->handle($this->user(), 'lesson.drawn', $this->classroom, ['student' => $student->name]);

        return $student->id;
    }

    public function resetDraw(): void
    {
        $this->authorizeActiveClass();
        $this->reset('drawnIds', 'drawnId', 'drawnName', 'drawKey', 'drawPostId', 'awardedPresets');
        $this->resetErrorBag('draw');
    }

    /**
     * Grant one of the classroom's point presets to the student the wheel stopped on.
     */
    public function awardDrawn(int $preset, ManageRewards $rewards): void
    {
        $this->authorizeActiveClass();
        abort_if($this->drawnId === null, 422);

        $choice = $this->pointPresets()[$preset] ?? null;
        abort_if($choice === null, 422);

        if (in_array($preset, $this->awardedPresets, true)) {
            return;
        }

        try {
            $rewards->award($this->user(), $this->classroom, $this->drawnId, $choice['points'], $choice['label'], $this->awardOperationId);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['draw' => Arr::first(Arr::flatten($exception->errors()))]);
        }

        $this->awardedPresets[] = $preset;
        $this->awardOperationId = (string) Str::uuid();
        $this->dispatch('sfx', sound: 'coin');
        $this->dispatch('toast', message: '+'.$choice['points'].' SenaCoins para '.ClassroomDisplayName::abbreviate((string) $this->drawnName).'.');
    }

    public function drawGroups(RecordAuditLog $recordAuditLog): void
    {
        $this->authorizeActiveClass();

        $data = $this->validate(['groupCount' => ['required', 'integer', 'between:2,20']], [], ['groupCount' => 'número de grupos']);
        $count = (int) $data['groupCount'];
        $names = $this->students()->inRandomOrder()->pluck('name');

        if ($names->count() < $count) {
            throw ValidationException::withMessages(['groupCount' => 'Escolha um número de grupos menor ou igual ao número de alunos matriculados.']);
        }

        $groups = array_fill(0, $count, []);
        foreach ($names as $index => $name) {
            $groups[$index % $count][] = $name;
        }

        $this->groups = $groups;
        $this->groupsKey = (string) Str::uuid();
        $this->groupsPostId = null;
        $recordAuditLog->handle($this->user(), 'lesson.teams_drawn', $this->classroom, ['title' => $count.' grupos · '.$names->count().' alunos']);
    }

    public function publishDraw(PublishPost $publisher): void
    {
        $this->authorizeActiveClass();
        abort_unless($this->drawKey && $this->drawnName, 422);

        $this->drawPostId = $publisher->handle($this->user(), $this->classroom, [
            'tool_key' => $this->drawKey,
            'type' => PostType::Draw,
            'title' => 'Resultado do sorteio',
            'body' => ClassroomDisplayName::abbreviate($this->drawnName).' foi sorteado(a).',
        ])->id;

        $this->dispatch('toast', message: 'Sorteio publicado no mural.');
    }

    public function publishGroups(PublishPost $publisher): void
    {
        $this->authorizeActiveClass();
        abort_unless($this->groupsKey && $this->groups, 422);

        $lines = [];
        foreach ($this->groups as $index => $group) {
            $lines[] = 'Grupo '.($index + 1).' · '.implode(', ', array_map(ClassroomDisplayName::abbreviate(...), $group));
        }

        $this->groupsPostId = $publisher->handle($this->user(), $this->classroom, [
            'tool_key' => $this->groupsKey,
            'type' => PostType::Groups,
            'title' => 'Grupos da aula',
            'body' => implode("\n", $lines),
        ])->id;

        $this->dispatch('toast', message: 'Grupos publicados no mural.');
    }

    public function render(RunLiveQuiz $runner): View
    {
        Gate::authorize('manage', $this->classroom);

        $active = $this->classroom->isActive();
        $wheelEntries = $active
            ? $this->students()->whereNotIn('id', $this->drawnIds)->orderBy('name')->orderBy('id')->get(['id', 'name'])
                ->map(fn (User $student) => ['id' => $student->id, 'label' => ClassroomDisplayName::abbreviate($student->name)])->all()
            : [];

        return view('livewire.classrooms.tools', [
            'activeRoom' => $runner->activeRoom($this->classroom),
            'quizzes' => $this->classroom->quizzes()->has('questions')->latest('id')->get(['id', 'title']),
            'finishedRooms' => LiveQuiz::query()->where('classroom_id', $this->classroom->id)
                ->where('phase', LiveQuiz::FINISHED)->latest('id')->limit(5)->get(['id', 'title', 'updated_at']),
            'toolTiles' => self::TILES,
            'wheelEntries' => $wheelEntries,
            'drawnShortName' => $this->drawnName === null ? null : ClassroomDisplayName::abbreviate($this->drawnName),
            'remainingStudents' => count($wheelEntries),
            'pointPresets' => $active && $this->drawnId !== null ? $this->pointPresets() : [],
            'pollTemplates' => self::POLL_TEMPLATES,
            'reflectionTemplates' => self::REFLECTION_TEMPLATES,
            'cloudTemplates' => self::CLOUD_TEMPLATES,
            'boxTemplates' => self::BOX_TEMPLATES,
        ]);
    }

    /**
     * Presets the wheel can grant, keyed by their position in the classroom's list.
     *
     * A preset without a label or without points is left out instead of failing the award.
     *
     * @return array<int, array{label: string, points: int}>
     */
    private function pointPresets(): array
    {
        $presets = [];

        foreach ($this->classroom->pointPresets() as $index => $preset) {
            $label = trim((string) ($preset['label'] ?? ''));
            $points = (int) ($preset['points'] ?? 0);

            if ($label !== '' && $points >= 1) {
                $presets[$index] = ['label' => $label, 'points' => $points];
            }
        }

        return $presets;
    }

    /** @return Builder<User> */
    private function students(): Builder
    {
        return User::query()->where('role', UserRole::Student)->whereHas('enrollments', fn ($query) => $query
            ->where('classroom_id', $this->classroom->id)->where('status', EnrollmentStatus::Active));
    }

    private function authorizeActiveClass(): void
    {
        Gate::authorize('manage', $this->classroom);
        if (! $this->classroom->refresh()->isActive()) {
            throw ValidationException::withMessages(['tools' => 'Reative a turma para usar as ferramentas de aula.']);
        }
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
