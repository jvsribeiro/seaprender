# Se Aprender

Plataforma de ensino gamificada para turmas de tecnologia. Laravel 13, Livewire 4, Tailwind 4, MySQL e Vite.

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

Cria administração, dois professores, duas turmas e 15 alunos fictícios. Cinco alunos também estudam na segunda turma, que tem uma solicitação pendente. O mural de exemplo traz um aviso fixado com reações e comentários, quiz já respondido, votação, reflexão, um formulário com respostas (uma delas marcada por tentativa de colar), um jogo do Se Pergunta e a lojinha liberada, com pontos, brindes e um resgate pendente. Pode rodar de novo sem duplicar nada, e não roda em produção.

Para testar a sala ao vivo, `php artisan db:seed --class=LiveQuizSeeder` abre o Quiz de HTML ao vivo na turma do João. Esse seeder só roda em ambiente local.

| Perfil | E-mail |
| --- | --- |
| Administração | `admin@example.test` |
| Professor | `joao.ribeiro@example.test` |
| Aluna | `ana.beatriz.souza@example.test` |

A senha das três é a de `DEMO_PASSWORD` no `.env`.

## Dar aula

Abra uma turma para acessar as ferramentas abaixo.

- **Mural** reúne avisos, materiais, quizzes, formulários, votações e reflexões de fim de aula. A turma reage (curti, amei, parabéns, entendi, tenho dúvida) e comenta. O professor fixa até 3 publicações no topo, fecha os comentários de uma publicação, vê quem marcou dúvida e pode usar **Melhorar texto com IA** no rascunho.
- **Formulários** têm perguntas de assinalar uma, assinalar várias, resposta curta e texto. Nos campos de texto o navegador bloqueia colar, copiar e arrastar. Nenhuma página consegue impedir isso por completo, então a resposta com tentativa de colar ou digitação suspeita chega ao professor com o aviso **Possível colagem**.
- **Progresso** mostra, aluno por aluno, o que já foi feito, o que está pendente e o que fechou sem resposta, com a linha do tempo do que cada um fez na turma.
- **Ferramentas** abre em um painel por vez: roleta de alunos (com pontos rápidos para quem foi sorteado), roleta livre, cronômetro, dado, placar de equipes, grupos, votação, reflexão e quiz ao vivo. **Tela cheia** prepara para o projetor.
- **Se Pergunta** guarda jogos separados dos quizzes. Monte perguntas à mão ou com IA, escolha o tema e o tempo da rodada. Use **Publicar e abrir** para colocar o convite no mural. A partida tem sala de espera, contagem de 3 segundos, pontuação por velocidade (de 1000 a 500 pontos por acerto) com bônus de sequência, placar entre as perguntas, pódio com confete e efeitos sonoros. No fim, os jogadores ganham pontos na lojinha conforme as regras da turma.
- **Quizzes** permite criar e publicar perguntas de múltipla escolha, à mão ou com IA. Um quiz com perguntas também pode servir de base para uma partida ao vivo.
- **Lojinha** já vem com pontos automáticos (responder quiz, acertar tudo, enviar formulário, votar, enviar reflexão, jogar e ficar no pódio) que o professor ajusta ou desliga, e com **Pontos rápidos** para dar pontos a vários alunos com um clique. O professor cadastra brindes e controla estoque. Os alunos veem os brindes e juntam pontos, mas só resgatam quando o professor clica em **Liberar lojinha**. Ao cancelar um pedido pendente, o professor devolve o brinde ao estoque e os pontos ao aluno.
- **Alunos** e **Acessos** cobrem matrículas, senhas temporárias e o relatório de uso: quem está on-line, quem entrou na turma, quando e o que fez. O professor gera senha temporária só para quem estuda apenas com ele. Se o aluno também está na turma de outro professor, a senha nova sai pela administração. Contas de professor ou da administração não entram como alunos.
- **Auditoria** permite ao professor filtrar o histórico da própria turma por categoria. O registro de uma reflexão guarda o evento de envio. O texto fica no mural e no progresso do aluno.

Em **Nova turma** ou **Editar**, a seção **Tema da turma** combina paleta e padrão de fundo. **Montar meu tema** libera as duas cores com prévia do cabeçalho. O tema aparece na turma, nos cartões e nas telas de quiz.

Para entrar numa turma, o aluno procura a turma em **Procurar turmas** e digita o código que o professor mostrou (o botão **Mostrar em tela grande** ajuda no projetor). Com o código certo, ele entra na hora. Sem o código não há como entrar. O link de convite já leva o código. Código errado conta como tentativa: depois de 10 erros em um minuto ou 30 em uma hora, inclusive pelo link de convite, a entrada fica bloqueada por um tempo. Quem foi removido ou recusado não volta pelo código. Matrículas feitas pelo professor ou importadas por CSV já entram ativas, e pedidos antigos ainda pendentes continuam em **Turma → Alunos**.

No primeiro acesso, o aluno e o professor recebem um tour guiado de cada tela. O botão **Ver o tour**, no menu, repete o tour da página.

A administração tem a ficha de cada pessoa em `/admin/usuarios`, com histórico, senha temporária e exclusão, e o registro completo em `/admin/auditoria`.

## Envio de arquivos

O mural aceita arquivos de até 12 MB, mas o PHP precisa permitir esse tamanho. No `php.ini`:

```ini
upload_max_filesize = 12M
post_max_size = 16M
```

## Assistente de IA

Com uma chave da OpenAI no `.env`, o professor ganha três atalhos: gerar perguntas de quiz e de Se Pergunta a partir de um pedido ou do arquivo da aula (PDF, DOCX, PPTX, TXT ou MD, até 10 MB), e melhorar o texto de uma publicação do mural.

```ini
OPENAI_API_KEY=
OPENAI_MODEL=gpt-6-luna
```

O modelo padrão é o `gpt-6-luna`, o mais barato da OpenAI que lê PDF e devolve JSON validado. Sem chave, os botões de IA não aparecem. Só o texto do professor e o arquivo da aula saem do servidor, nunca dados de alunos, e a OpenAI recebe o pedido com `store: false`. Cada professor tem até 30 pedidos por hora. O resultado é um rascunho: as perguntas chegam ao editor e o texto ao campo da publicação para o professor revisar, nada é publicado sozinho. A integração fica em `App\Support\Ai`, atrás do contrato `App\Contracts\LessonAssistant`.

## Perfis

Toda conta nova é de aluno. Para tornar uma conta professor ou administrador:

```bash
php artisan app:set-user-role email@exemplo.com teacher
```

Depois disso, a administração também troca perfis em `/admin/usuarios`.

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
