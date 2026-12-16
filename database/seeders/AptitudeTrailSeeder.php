<?php

namespace Database\Seeders;

use App\Actions\Aptitudes\AcknowledgeFeedback;
use App\Actions\Aptitudes\SaveAptitudes;
use App\Actions\Aptitudes\SaveAssessment;
use App\Actions\Aptitudes\SaveFinalReview;
use App\Models\Classroom;
use App\Models\User;
use App\Support\AptitudeCatalog;
use App\Support\ClassroomProgress;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Fictitious trails for the demo class: most are running, one is finished and two did not start.
 */
class AptitudeTrailSeeder extends Seeder
{
    /**
     * Aptitudes of the subject. Three themes of the starter list come after them.
     */
    private const SUBJECT_APTITUDES = [
        ['name' => 'Estrutura em HTML', 'description' => 'Monta a página com títulos, listas, imagens e links no lugar certo.'],
        ['name' => 'Estilo com CSS', 'description' => 'Deixa a página organizada e fácil de ler no celular e no computador.'],
        ['name' => 'Resolução de problemas', 'description' => 'Encontra o erro, testa uma correção e explica o que mudou.'],
    ];

    private const GENERAL_APTITUDES = ['Criatividade e iniciativa', 'Colaboração e comunicação', 'Autonomia digital'];

    /**
     * Moments of the class, spread from its first day to today.
     */
    private const MOMENTS = ['Ponto de partida', 'Página de receitas em HTML', 'Projeto em grupo: site da escola'];

    /**
     * Levels of each student in each moment, one digit per aptitude. Zero is an aptitude not seen, blank a moment missed.
     */
    private const LEVELS = [
        'ana.beatriz.souza' => ['112021', '223022', '334233'],
        'caio.nascimento' => ['222112', '332223', '443334'],
        'yara.potiguara' => ['111020', '212121', '322232'],
        'kenji.tanaka' => ['332233', '343233', '444343'],
        'lucas.oliveira' => ['112111', '221111', '221121'],
        'mariana.santos' => ['211021', '322122', '323233'],
        'thiago.ferreira' => ['121010', '222021', ''],
        'julia.almeida' => ['222222', '333222', ''],
        'rafael.lima' => ['111110', '121111', ''],
        'camila.rocha' => ['212121', '', '323232'],
        'aline.nakamura' => ['111011', '', ''],
        'pedro.henrique.dias' => ['221021', '', ''],
        'luana.cardoso' => ['112020', '', ''],
    ];

    /**
     * Comment and next step of each moment.
     */
    private const FEEDBACK = [
        'ana.beatriz.souza' => [
            ['Já organiza o texto com títulos e parágrafos. Nas imagens, ainda confunde o caminho do arquivo.', 'Refazer o exercício das imagens com as três pastas da aula.'],
            ['A página ficou bem dividida. Você achou sozinha o link quebrado e explicou o erro para a colega.', 'Usar classes no CSS em vez de repetir o estilo em cada tag.'],
            ['Cuidou da página inicial do grupo do começo ao fim, e ela abre bem no celular.', 'Testar a página com o teclado e arrumar a ordem dos links.'],
        ],
        'caio.nascimento' => [
            ['Chegou conhecendo as tags principais. Trabalha rápido e pula a conferência.', 'Passar a página no validador antes de entregar.'],
            ['Validou a página e corrigiu quatro avisos por conta própria.', 'Mostrar para alguém da turma como você usa o validador.'],
            ['Montou o menu do projeto e ajudou dois colegas com o CSS, explicando sem fazer por eles.', 'Publicar o projeto em um endereço próprio.'],
        ],
        'lucas.oliveira' => [
            ['Participa e faz perguntas boas. Precisa de apoio para começar a página do zero.', 'Copiar à mão a estrutura básica e marcar o que cada linha faz.'],
            ['A lista de ingredientes ficou certa. O cabeçalho saiu com ajuda.', 'Montar um cabeçalho sozinho e me mostrar na próxima aula.'],
            ['Cuidou da agenda do grupo e avisou quando travou. Os erros de CSS ainda pedem ajuda.', 'Vamos rever seletores juntos no começo da próxima aula.'],
        ],
    ];

    private const FINISHED = 'caio.nascimento';

    public function run(SaveAptitudes $saveAptitudes, SaveAssessment $saveAssessment, SaveFinalReview $saveFinalReview, AcknowledgeFeedback $acknowledgeFeedback): void
    {
        $classroom = Classroom::query()->where('name', 'Programação Web T1')
            ->whereRelation('teacher', 'email', 'joao.ribeiro@example.test')
            ->first();

        if (app()->isProduction() || ! $classroom?->isActive() || ! $classroom->trail_enabled || $classroom->aptitudes()->exists()) {
            return;
        }

        DB::transaction(function () use ($classroom, $saveAptitudes, $saveAssessment, $saveFinalReview, $acknowledgeFeedback) {
            $saveAptitudes->handle($classroom->teacher, $classroom, [
                ...self::SUBJECT_APTITUDES,
                ...collect(AptitudeCatalog::STARTER)->whereIn('name', self::GENERAL_APTITUDES)->all(),
            ]);

            $aptitudeIds = $classroom->aptitudes()->inUse()->pluck('id')->all();
            $students = ClassroomProgress::students($classroom)->get()->keyBy(fn (User $student): string => str($student->email)->before('@')->value());
            $days = max(0, (int) $classroom->starts_on->diffInDays(today()));

            foreach (array_intersect_key(self::LEVELS, $students->all()) as $key => $moments) {
                foreach (array_filter($moments) as $index => $levels) {
                    [$comment, $nextStep] = self::FEEDBACK[$key][$index] ?? [null, null];

                    $assessment = $saveAssessment->handle($classroom->teacher, $classroom, $students[$key]->id, null, [
                        'title' => self::MOMENTS[$index],
                        'assessed_on' => today()->subDays((int) round($days * (2 - $index) / 2))->toDateString(),
                        'comment' => $comment,
                        'next_step' => $nextStep,
                    ], array_filter(array_combine($aptitudeIds, array_map(intval(...), str_split($levels)))));

                    if ($index < 2) {
                        $acknowledgeFeedback->handle($students[$key], $assessment, $assessment->version());
                    }
                }
            }

            if ($students->has(self::FINISHED)) {
                $saveFinalReview->handle(
                    $classroom->teacher,
                    $classroom,
                    $students[self::FINISHED]->id,
                    "Caio começou a turma fazendo páginas com pressa e terminou revisando o próprio trabalho antes de entregar.\nHoje monta e estiliza uma página completa por conta própria e explica as escolhas para os colegas.",
                    'Seguir para JavaScript e levar o projeto da escola para o portfólio.',
                );
            }
        });
    }
}
