# ZeraFase

Plataforma de ensino gamificada para turmas de tecnologia, com o SenaCoin como moeda da turma. Laravel 13, Livewire 4, Tailwind 4, MySQL e Vite.

Requer PHP 8.3 ou mais novo e Node 20.19 ou 22.12+. O `composer.json` fixa a plataforma em PHP 8.3, então o `composer.lock` sempre instala em servidores 8.3. O banco padrão é MySQL 8.4, e a suíte também passa em PostgreSQL 17 e SQLite.

## Rodar o projeto

Com o Docker aberto:

```bash
docker compose up -d mysql
```

O container cria os bancos `se_aprender` e `se_aprender_test`. Se a porta 3306 já estiver ocupada por outro MySQL, suba com `FORWARD_DB_PORT=3307 docker compose up -d mysql` e use `DB_PORT=3307` no `.env`. Também dá para usar um MySQL 8 que já esteja rodando: crie os dois bancos e um usuário com acesso a eles, e ajuste o `DB_*` no `.env`.

```bash
composer run dev
```

Abra http://localhost:8000.

## Instalar em outra máquina

```bash
composer run setup
```

## Dados de demonstração

```bash
php artisan db:seed
```

Cria administração, dois professores (João, de Informática, e Renata, de Redes), duas turmas e 15 alunos fictícios. Cinco alunos também estudam na segunda turma, que tem uma solicitação pendente. O mural de exemplo traz um aviso fixado com reações e comentários, quiz já respondido, votação, reflexão, um formulário com respostas (uma delas marcada por tentativa de colar), um jogo do Se Pergunta, a lojinha liberada, com pontos, brindes e um resgate pendente, e as trilhas de aptidões da turma do João, uma delas com relatório final. Pode rodar de novo sem duplicar nada, e não roda em produção.

Se o banco já tinha os dados de exemplo, `php artisan db:seed --class=AptitudeTrailSeeder` cria só as trilhas.

Para testar a sala ao vivo, `php artisan db:seed --class=LiveQuizSeeder` abre o Quiz de HTML ao vivo na turma do João. Esse seeder só roda em ambiente local.

| Perfil | E-mail |
| --- | --- |
| Administração | `admin@example.test` |
| Professor | `joao.ribeiro@example.test` |
| Aluna | `ana.beatriz.souza@example.test` |

A senha das três é a de `DEMO_PASSWORD` no `.env`.

## Dar aula

Abra uma turma para acessar as ferramentas abaixo.

- **Mural** reúne avisos, materiais, dicas da matéria, quizzes, formulários, votações, nuvens de palavras, cartões de revisão, caixas de dúvidas e reflexões de fim de aula. Em cada publicação o professor escolhe, na hora ou depois pelo menu **⋯**, se ela conta como atividade. O que conta entra no progresso e nas **Atividades feitas** do aluno, e numa publicação sem pergunta ele mesmo marca que já fez. A turma reage (curti, amei, parabéns, entendi, tenho dúvida) e comenta. O professor fixa até 3 publicações no topo, fecha os comentários de uma publicação, vê quem marcou dúvida e pode usar **Melhorar texto com IA** no rascunho.
- **Formulários** têm perguntas de assinalar uma, assinalar várias, resposta curta, texto e envio de arquivo (imagem, PDF, Word ou PowerPoint). Só o professor da turma e o aluno que enviou abrem o arquivo. Nos campos de texto o navegador bloqueia colar, copiar e arrastar. Nenhuma página consegue impedir isso por completo, então a resposta com tentativa de colar ou digitação suspeita chega ao professor com o aviso **Possível colagem**. Para liberar, o professor marca **Permitir copiar e colar nas respostas de texto** na configuração do formulário: o aluno é avisado antes de começar, e as respostas enviadas com a opção ligada não recebem o aviso.
- **Copiar link** leva qualquer atividade para o Teams. O link aparece assim que o professor publica e continua no menu **⋯** da publicação e nas abas Quizzes, Formulários e Se Pergunta. Quem clica entra na conta e cai direto na atividade. Só abre para quem está na turma: para os outros, a página nem diz se a atividade existe. Quem ainda não tem conta se cadastra, entra na turma com o código e abre o link de novo. O link usa o endereço em que o professor está: copiado em `localhost`, só abre naquele computador.
- **Progresso** mostra, aluno por aluno, o que já foi feito, o que está pendente e o que fechou sem resposta, com a linha do tempo do que cada um fez na turma.
- **Trilha** mostra a aptidão de cada aluno na matéria, do começo ao fim da turma. O professor escolhe até 10 aptidões, a partir de uma lista pronta, e avalia durante o curso, um aluno por vez ou todos em **Avaliar a turma**. Cada avaliação guarda o nível de cada aptidão (1 Ainda não mostra, 2 Mostra com ajuda, 3 Faz por conta própria, 4 Vai além), o comentário e o próximo passo. Com isso se montam o mapa, as barras que comparam o início com hoje, a evolução e o relatório parcial. No fim da turma, o professor escreve o parecer e entrega o **Relatório final**, que dá para imprimir ou salvar em PDF. O aluno recebe um aviso, vê só a própria trilha e confirma que leu. Os números são contagens, nunca médias, e participação e SenaCoins não mudam nível. Nada da trilha vai para a IA. Quem não quer usar desliga em **Editar**, na turma: a aba e os relatórios somem para todos, e as avaliações ficam guardadas até ligar de novo. As fontes estão em [Referências da trilha](#referências-da-trilha).
- **Ferramentas** abre em um painel por vez: roleta de alunos (com SenaCoins para quem foi sorteado), roleta livre, cronômetro, dado, placar de equipes, grupos, votação, nuvem de palavras, caixa de dúvidas, cartões de revisão, reflexão e quiz ao vivo. **Tela cheia** prepara para o projetor, também a nuvem e os cartões no mural. Na nuvem, cada aluno manda até 3 palavras e as repetidas crescem. Na caixa, os colegas leem a dúvida sem o nome de quem perguntou e votam nas que também têm. Nos cartões, o aluno vira frente e verso, e o professor vê quais a turma mais quer rever. A roleta, o dado, o cronômetro e o placar tocam sons 8-bit.
- **Se Pergunta** guarda jogos separados dos quizzes. Monte perguntas à mão ou com IA, escolha o tema e o tempo da rodada. Cada jogo tem **Publicar e abrir** (abre a sala e coloca o convite no mural), **Abrir sala** (só a sala) e **Editar jogo**. Com uma partida aberta, o topo da aba mostra **Voltar à partida** e **Finalizar partida**. As três partidas finalizadas mais recentes de cada jogo ficam no cartão, com a data, quantos jogaram e **Ver respostas**. A partida tem sala de espera, contagem de 3 segundos, pontuação por velocidade (de 1000 a 500 pontos por acerto) com bônus de sequência, placar entre as perguntas, pódio com confete e efeitos sonoros. No fim, os jogadores ganham SenaCoins pela participação e pelo pódio, na hora ou quando o professor liberar.
- **Quizzes** permite criar e publicar perguntas de múltipla escolha, à mão ou com IA. O professor define quantos SenaCoins o quiz vale, e o aluno ganha a parte que acertou, na hora ou quando o professor liberar. Formulários seguem a mesma escolha. Um quiz com perguntas também pode servir de base para uma partida ao vivo.
- **Lojinha** funciona com SenaCoins. A turma ganha SenaCoins sozinha ao responder quiz, enviar formulário, votar, enviar reflexão, mandar palavras para uma nuvem, terminar os cartões de revisão, curtir e comentar uma publicação que vale SenaCoins, jogar e ficar no pódio, com valores padrão que o professor ajusta ou desliga. O botão **Dar SenaCoins**, no topo da turma, dá SenaCoins a vários alunos com um clique, por um motivo pronto ou outro valor. O professor cadastra brindes e controla estoque. Os alunos veem os brindes e juntam SenaCoins, mas só resgatam quando o professor clica em **Liberar lojinha**. Ao cancelar um pedido pendente, o professor devolve o brinde ao estoque e os SenaCoins ao aluno.
- **Alunos** e **Acessos** cobrem matrículas, senhas temporárias e o relatório de uso: quem está on-line, quem entrou na turma, quando e o que fez. O professor gera senha temporária só para quem estuda apenas com ele. Se o aluno também está na turma de outro professor, a senha nova sai pela administração. Contas de professor ou da administração não entram como alunos.
- **Auditoria** permite ao professor filtrar o histórico da própria turma por categoria. O registro de uma reflexão guarda o evento de envio. O texto fica no mural e no progresso do aluno.

O aluno vê o saldo de SenaCoins no canto da tela e o histórico em **Meus SenaCoins**. O sininho avisa SenaCoins recebidos, atividades novas e pedidos da lojinha, e se atualiza sozinho a cada 10 segundos. Os sons 8-bit só tocam depois de uma ação da pessoa, e o botão de som no topo desliga todos.

O **Ranking**, no menu, mostra quem mais ganhou SenaCoins em cada turma. Ele começa desligado, e o professor liga ou desliga por turma, porque ranking nem sempre ajuda. O aluno vê até o 10º lugar, com os colegas pelo primeiro nome e a inicial, e sempre a própria posição. Gastar na lojinha não tira ninguém do lugar.

**Encerrar turma** deixa a turma só para leitura: o aluno continua vendo o mural, as atividades e os SenaCoins, mas ninguém publica, responde nem resgata, e o código de entrada para de funcionar. As turmas encerradas ficam numa seção própria da lista. O professor ou a administração pode reabrir ou **Excluir de vez**, digitando o nome da turma para confirmar.

Em **Nova turma** ou **Editar**, a seção **Tema da turma** combina paleta e padrão de fundo. São 13 temas prontos, com opções para várias matérias: Computador dev, Redes, Biblioteca, Laboratório, Exatas, Gestão e negócios, Elétrica e Artes e design, além dos cinco temas originais. **Montar meu tema** libera as duas cores com prévia do cabeçalho. O tema aparece na turma, nos cartões e nas telas de quiz.

Para entrar numa turma, o aluno procura a turma em **Procurar turmas** e digita o código que o professor mostrou (o botão **Mostrar em tela grande** ajuda no projetor). Com o código certo, o pedido vai para a aba **Aprovação de alunos**, e o aluno recebe um aviso quando o professor responde. Sem o código não há como entrar. O link de convite já leva o código. Código errado conta como tentativa: depois de 10 erros em um minuto ou 30 em uma hora, inclusive pelo link de convite, a entrada fica bloqueada por um tempo. Quem foi removido ou recusado não volta pelo código. Matrículas feitas pelo professor ou importadas por CSV já entram ativas.

No primeiro acesso, o aluno e o professor recebem um tour guiado de cada tela. O botão **Ver o tour**, no menu, repete o tour da página.

A administração tem a ficha de cada pessoa em `/admin/usuarios`, com histórico, senha temporária e exclusão, o relatório de participação em `/admin/participacao` e o registro completo em `/admin/auditoria`.

**Participação** mostra quem participa mais e quem participa menos nas turmas em andamento. A participação é a parte das atividades publicadas (quizzes, formulários, reflexões, votações, nuvens de palavras, cartões de revisão e publicações marcadas como atividade) que o aluno já fez, como na aba Progresso. A página traz os alunos que mais e que menos participam, quantos estão sem acessar há 7 dias ou mais, quantos não fizeram nenhuma atividade e um resumo por turma com o professor e a área dele. Dá para filtrar por turma e pela área do professor.

## Referências da trilha

A trilha é do ZeraFase. Estas fontes orientaram cada parte dela, e citar uma instituição não quer dizer que ela aprovou o projeto.

- [LDB, Lei nº 9.394/1996, art. 24, inciso V](https://www.planalto.gov.br/ccivil_03/leis/l9394.htm): avaliar o período inteiro e dar mais peso ao caminho do que a uma prova final. O artigo trata da educação básica e aqui serve de princípio.
- [Senac, Avaliação da aprendizagem, 2. ed., 2022](https://espacodocente.senac.br/wp-content/uploads/2024/04/DocTec5_AvaliacaoApren_2022.pdf): observar no começo, durante e no fim, escrever cada aptidão como uma ação e mostrar ao aluno tudo o que foi registrado.
- [Senac, Marcas formativas, 2024](https://espacodocente.senac.br/wp-content/uploads/2024/04/DocTec10_MarcasFormativas_2024_v6.pdf): os temas da lista inicial de aptidões, com as nossas palavras.
- [Brookhart, 2018](https://doi.org/10.3389/feduc.2018.00022): quatro níveis, descritos pelo que se vê no trabalho do aluno, sem elogio nem nota.
- [Hattie e outros, 2021](https://doi.org/10.3389/feduc.2021.645758): o campo **Próximo passo**, o tipo de comentário que mais melhorou os textos no estudo.
- [Law e outros, 2016](https://nzjohng.github.io/publications/papers/vlhcc2016_2.pdf): barras como leitura principal e o mapa como visão geral.

## Acessibilidade

O botão **Acessibilidade**, no topo de todas as páginas, muda o tamanho da letra (até 200%), o contraste, a fonte, o espaçamento, o destaque dos links e as animações, lê a página em voz alta e abre a tradução para Libras. As escolhas ficam no navegador da pessoa.

A tradução é do [VLibras](https://vlibras.gov.br), do governo federal, carregado do servidor deles: sem internet, o resto do menu continua funcionando. A tradução é automática e não substitui um intérprete. A leitura em voz alta usa as vozes instaladas no aparelho.

## Envio de arquivos

O mural aceita arquivos de até 12 MB, e as respostas de formulário, de até 10 MB, mas o PHP precisa permitir esse tamanho. Com um limite menor no PHP, as telas mostram o limite real. No `php.ini`:

```ini
upload_max_filesize = 12M
post_max_size = 16M
```

## Assistente de IA

Com uma chave da OpenAI no `.env`, o professor ganha seis atalhos: gerar perguntas de quiz e de Se Pergunta a partir de um pedido ou do arquivo da aula (PDF, DOCX, PPTX, TXT ou MD, até 10 MB), escrever uma publicação do mural a partir do arquivo da aula (**Post com IA a partir de arquivo**), escrever uma dica a partir do que ele fala sobre o assunto ou do arquivo (**Dica da matéria com IA**), montar cartões de revisão e melhorar o texto de uma publicação.

```ini
OPENAI_API_KEY=
OPENAI_MODEL=gpt-6-luna
```

O modelo padrão é o `gpt-6-luna`, o mais barato da OpenAI que lê PDF e devolve JSON validado. Sem chave, os botões de IA não aparecem. Só o texto do professor e o arquivo da aula saem do servidor, nunca dados de alunos, e a OpenAI recebe o pedido com `store: false`. Cada professor tem até 30 pedidos por hora. O resultado é um rascunho: as perguntas e os cartões chegam ao editor e o texto ao campo da publicação para o professor revisar, nada é publicado sozinho. O arquivo usado na dica e nos cartões só é lido pela IA e não vai para a turma. A integração fica em `App\Support\Ai`, atrás do contrato `App\Contracts\LessonAssistant`.

Se a IA responder que o servidor não conseguiu abrir uma conexão segura (erro cURL 60), o PHP não tem a lista de certificados. Aponte `curl.cainfo` e `openssl.cafile` do `php.ini` para um arquivo `cacert.pem` e reinicie o servidor.

O professor liga ou desliga a própria IA na engrenagem do menu, em **Usar a IA**. A administração liga ou desliga para todos os professores em `/admin/usuarios`, em **IA dos professores**. Com a IA desligada, os botões somem e o servidor recusa o pedido.

## Perfis

Toda conta nova é de aluno. O sistema tem uma só conta de administração. Para criar a primeira, ou para tornar uma conta professor já com a área em que dá aula:

```bash
php artisan app:set-user-role email@exemplo.com admin
php artisan app:set-user-role email@exemplo.com teacher --area="Informática"
```

Depois disso, a administração troca perfis em `/admin/usuarios`. Ao tornar alguém professor, ela informa a área, que pode trocar depois em **Trocar área**. Enquanto existir uma administração, ninguém mais vira administrador.

- **Administração** acompanha todas as turmas, mas não cria turma nem conteúdo. Em cada turma ela vê **Progresso**, **Trilha** (só leitura), **Alunos**, **Acessos** e **Auditoria**, e pode encerrar, reabrir e excluir a turma.
- **Professor** cria as próprias turmas e vê só as turmas que criou.
- **Aluno** entra nas turmas com o código do professor.

## Testes

```bash
php artisan test
```

A suíte usa SQLite em memória e não depende do `npm run build`. Para rodar no MySQL, no banco de testes criado pelo `compose.yaml`:

```bash
DB_CONNECTION=mysql DB_DATABASE=se_aprender_test php artisan test
```

## Documentação

- [Prompt mestre](docs/PROMPT_MESTRE.md)
- [Validação do prompt](docs/VALIDACAO_PROMPT.md)
- [PRD](docs/PRD.md)
- [Arquitetura](docs/ARQUITETURA.md)
- [Roadmap](docs/ROADMAP.md)
- [Progresso](docs/PROGRESSO.md)
- [Checklist de aceite](docs/CHECKLIST_ACEITE.md)
- [Créditos de assets](docs/ASSET_CREDITS.md)
