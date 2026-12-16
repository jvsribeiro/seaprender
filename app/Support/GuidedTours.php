<?php

namespace App\Support;

use App\Models\User;

/**
 * First-visit walkthroughs. Each tour belongs to one page and one audience, and is shown once per user.
 */
final class GuidedTours
{
    /**
     * @var array<string, array{route: string, student: bool, steps: list<array{target: string|null, title: string, text: string}>}>
     */
    private const TOURS = [
        'student-welcome' => [
            'route' => 'dashboard',
            'student' => true,
            'steps' => [
                ['target' => null, 'title' => 'Boas-vindas ao ZeraFase!', 'text' => 'Aqui você acompanha suas turmas, responde atividades, joga o Se Pergunta e junta SenaCoins. Em menos de um minuto eu mostro o caminho.'],
                ['target' => '[data-tour="nav-browse"]', 'title' => 'Entre na sua turma', 'text' => 'Abra "Procurar turmas" e digite o código que o professor passou. O professor aprova o seu pedido e a turma abre para você.'],
                ['target' => '[data-tour="nav-classrooms"]', 'title' => 'Suas turmas', 'text' => 'Depois de entrar, a turma fica guardada aqui. É por este caminho que você volta ao mural, aos quizzes e à lojinha.'],
                ['target' => '[data-tour="nav-dashboard"]', 'title' => 'Seu painel', 'text' => 'O painel mostra o seu progresso em cada turma e o que ainda está pendente.'],
                ['target' => '[data-tour="tour-replay"]', 'title' => 'Tudo pronto!', 'text' => 'Quer rever este passeio? Abra a engrenagem, aqui no menu, e escolha "Ver o tour". Lá também dá para trocar a senha.'],
            ],
        ],
        'student-browse' => [
            'route' => 'classrooms.browse',
            'student' => true,
            'steps' => [
                ['target' => '[data-tour="browse-search"]', 'title' => '1. Procure a turma', 'text' => 'Digite o nome da turma, do curso ou do professor.'],
                ['target' => null, 'title' => '2. Peça para entrar', 'text' => 'Digite o código que o professor mostrou na aula. Turma privada não aparece na lista: use o campo do código no fim da página. Depois é só esperar o professor aprovar.'],
            ],
        ],
        'student-classroom' => [
            'route' => 'classrooms.show',
            'student' => true,
            'steps' => [
                ['target' => null, 'title' => 'Esta é a sua turma', 'text' => 'Cada aba guarda um tipo de atividade. Veja o que dá para fazer em cada uma.'],
                ['target' => '[data-tour="tab-mural"]', 'title' => 'Mural', 'text' => 'Os avisos e as atividades do professor aparecem aqui. Você pode reagir, comentar e avisar quando tiver dúvida.'],
                ['target' => '[data-tour="tab-quizzes"]', 'title' => 'Quizzes', 'text' => 'Perguntas de múltipla escolha. Você responde uma vez e já vê o resultado.'],
                ['target' => '[data-tour="tab-formularios"]', 'title' => 'Formulários', 'text' => 'Atividades com perguntas para marcar, para escrever e para enviar arquivo. O texto é digitado na hora: copiar e colar ficam desligados, a não ser que o professor libere.'],
                ['target' => '[data-tour="tab-se-pergunta"]', 'title' => 'Se Pergunta', 'text' => 'O jogo ao vivo da turma. Quanto mais rápido você acerta, mais pontos faz.'],
                ['target' => '[data-tour="tab-loja"]', 'title' => 'Lojinha', 'text' => 'Participar rende SenaCoins. Quando o professor liberar a lojinha, você troca os SenaCoins por brindes.'],
                ['target' => '[data-tour="tab-progresso"]', 'title' => 'Progresso', 'text' => 'Confira o que você já fez e o que ainda falta fazer.'],
                ['target' => '[data-tour="tab-trilha"]', 'title' => 'Trilha', 'text' => 'Os comentários do professor sobre você, o mapa das suas aptidões e o próximo passo. No fim da turma, o relatório final fica aqui.'],
            ],
        ],
        'teacher-welcome' => [
            'route' => 'dashboard',
            'student' => false,
            'steps' => [
                ['target' => null, 'title' => 'Boas-vindas ao ZeraFase!', 'text' => 'Mural, quizzes, formulários, jogo ao vivo, ferramentas de aula e lojinha de SenaCoins em um só lugar. Veja por onde começar.'],
                ['target' => '[data-tour="nav-classrooms"]', 'title' => 'Crie a sua turma', 'text' => 'Em "Turmas" você cria a turma. Ela ganha um código: os alunos pedem para entrar com ele e você aprova.'],
                ['target' => '[data-tour="nav-ranking"]', 'title' => 'Ranking', 'text' => 'Um ranking da turma por SenaCoins ganhos. Ele começa desligado: você liga só nas turmas em que achar que ajuda.'],
                ['target' => '[data-tour="tour-replay"]', 'title' => 'Passeio em cada tela', 'text' => 'Ao abrir uma turma, outro passeio rápido apresenta cada ferramenta. Para rever, abra a engrenagem no menu e escolha "Ver o tour".'],
            ],
        ],
        'teacher-classroom' => [
            'route' => 'classrooms.show',
            'student' => false,
            'steps' => [
                ['target' => '[data-tour="classroom-code"]', 'title' => 'Código da turma', 'text' => 'Mostre este código na aula. O aluno digita o código e o pedido chega na aba Aprovação de alunos. Só entra quem tem o código e a sua aprovação.'],
                ['target' => '[data-tour="tab-mural"]', 'title' => 'Mural', 'text' => 'Publique avisos, slides, links e dicas, e escolha o que conta como atividade. A IA ajuda a escrever, e a turma reage e comenta.'],
                ['target' => '[data-tour="tab-quizzes"]', 'title' => 'Quizzes', 'text' => 'Crie quizzes de múltipla escolha. A IA gera as perguntas a partir de um assunto ou do arquivo da sua aula.'],
                ['target' => '[data-tour="tab-formularios"]', 'title' => 'Formulários', 'text' => 'Envie perguntas para marcar, para escrever e para o aluno enviar um arquivo. As respostas escritas são digitadas: copiar e colar ficam bloqueados, a não ser que você libere no formulário.'],
                ['target' => '[data-tour="tab-se-pergunta"]', 'title' => 'Se Pergunta', 'text' => 'O jogo ao vivo no estilo quiz de auditório, com música, ranking e pódio.'],
                ['target' => '[data-tour="tab-loja"]', 'title' => 'Lojinha', 'text' => 'Os SenaCoins entram sozinhos quando o aluno participa. Cadastre brindes e libere os resgates quando quiser.'],
                ['target' => '[data-tour="tab-ferramentas"]', 'title' => 'Ferramentas da aula', 'text' => 'Roleta de alunos, grupos, cronômetro, placar, nuvem de palavras, cartões de revisão, caixa de dúvidas e mais.'],
                ['target' => '[data-tour="tab-trilha"]', 'title' => 'Trilha de aptidões', 'text' => 'Escolha as aptidões da matéria e avalie cada aluno durante o curso. O mapa, o gráfico e o relatório final se montam com as suas avaliações.'],
                ['target' => '[data-tour="tab-aprovacao"]', 'title' => 'Aprovação de alunos', 'text' => 'Os pedidos para entrar na turma chegam aqui e no sininho. Aprove ou recuse cada um.'],
                ['target' => '[data-tour="tab-alunos"]', 'title' => 'Alunos e acessos', 'text' => 'Acompanhe quem entrou, quem fez as atividades e quem precisa de ajuda. Em "Ver desempenho" aparece de onde vieram os SenaCoins de cada aluno.'],
            ],
        ],
    ];

    /**
     * Name of the tour of the page the user is on, when there is one for their role.
     */
    public static function forRoute(User $user, ?string $routeName): ?string
    {
        // The tours show how to teach and how to take part. The administrator does neither.
        if ($user->isAdmin()) {
            return null;
        }

        foreach (self::TOURS as $name => $tour) {
            if ($tour['route'] === $routeName && $tour['student'] === $user->isStudent()) {
                return $name;
            }
        }

        return null;
    }

    public static function exists(string $tour): bool
    {
        return isset(self::TOURS[$tour]);
    }

    /**
     * @return list<array{target: string|null, title: string, text: string}>
     */
    public static function steps(string $tour): array
    {
        return self::TOURS[$tour]['steps'] ?? [];
    }
}
