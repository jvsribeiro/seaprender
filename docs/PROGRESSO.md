# Progresso

Atualizado em 13/12/2026. Ao retomar, continuar pelo primeiro item aberto.

## Fase 0 — Base

- [x] Projeto Laravel 13.40 com PHP 8.4, SQLite, Tailwind 4 e Vite 8
- [x] Nome, idioma pt_BR e fuso America/Sao_Paulo configurados
- [x] Prompt mestre revisado e validado
- [x] PRD, arquitetura, roadmap, créditos e checklist de aceite
- [x] Landing de uma tela com cadastro e login
- [x] Cadastro, login e logout com Fortify
- [x] Painel inicial protegido por autenticação
- [x] Mensagens de erro em português

### Evidências

| Verificação | Resultado |
| --- | --- |
| `php artisan test` | 12 testes, 41 asserções, todos passando |
| `npm run build` | Concluído |
| Navegador, 360px | Erro de senha, cadastro, painel, logout, senha errada e login corretos |
| Navegador, 1280×800 | Sem rolagem nem estouro horizontal |
| Teclado | Tab percorre abas e campos, com foco visível |
| `pint --test` | Passando |
| Contraste da paleta | Calculado; regras no prompt mestre |

## Fase 1 — Fundação

- [x] PostgreSQL 17 e Redis 8 via Docker
- [x] Livewire 4 e Boost
- [x] Design system: botões, cards, badges, modal, toasts, estados vazios e páginas de erro
- [x] Layout autenticado com menu lateral e menu móvel
- [x] Recuperação de senha, sem revelar quais e-mails têm conta
- [x] Limite de cadastros por rede
- [x] Perfis, Policies e troca de perfil pela administração
- [x] Turmas: criar, editar, arquivar, reativar e trocar código
- [x] Catálogo: o aluno busca a turma e se inscreve
- [x] Matrícula por código, link de convite, inclusão manual e CSV
- [x] Auditoria e seeders

### Evidências

| Verificação | Resultado |
| --- | --- |
| `php artisan test` em SQLite | 130 testes, todos passando |
| `php artisan test` em PostgreSQL | 130 testes, todos passando |
| `npm run build` | Concluído |
| Navegador, 452px | Cadastro entra logado, busca por professor, inscrição e toast, sem estouro horizontal |
| Navegador, 1280×800 | Lista de alunos, modal com foco e Esc, troca de código |
| Navegador, outra professora | Turma alheia devolve 404 |

## Ferramentas de aula

Adiantado das fases 2, 3 e 9 a pedido do professor.

- [x] Logo original em todas as telas
- [x] Mural com aviso, atividade, exercício, slide, link e quiz
- [x] Curtidas e registro de quem viu cada publicação
- [x] Arquivos privados da turma, com download autorizado
- [x] Matérias da turma, com filtro no mural
- [x] Quiz: rascunho, publicação, resposta única, correção e resultados
- [x] IA da OpenAI (`gpt-6-luna`) para gerar perguntas de quiz e Se Pergunta e melhorar textos do mural
- [x] Relatório de acessos da turma
- [x] Auditoria com login, tentativa errada, turma aberta, download e filtros
- [x] Ficha do usuário, senha temporária com troca obrigatória e exclusão

### Evidências

| Verificação | Resultado |
| --- | --- |
| Navegador, 1280×800 | Professor, aluna e administração em todas as abas |
| Navegador, 375px | Mural e resultado do quiz sem estouro horizontal |
| Slide com PDF | Envio, publicação e download reais pelo navegador |
| Quiz | Sem gabarito na página antes do envio, 2 de 3 após responder |

### Pendências

- [ ] Entrega de atividade pelo aluno
- [x] Comentários, reações e publicações fixadas no mural
- [ ] Atualização ao vivo do mural com Reverb
- [ ] Verificação de vírus nos arquivos enviados
- [ ] Limite por IP em "Esqueci a senha"
- [ ] Content-Security-Policy

Fases seguintes em [ROADMAP.md](ROADMAP.md).

## Participação, progresso e identidade da turma

- [x] Progresso por aluno e por turma com publicações abertas, quizzes e reflexões
- [x] Resumos particulares e resultados recentes de partidas no progresso do aluno
- [x] Reflexão de fim de aula e votação com um voto por aluno no mural
- [x] Quiz ao vivo com sala de espera, tempo por pergunta, gabarito e classificação
- [x] Sorteio de alunos sem repetição no ciclo e formação de grupos
- [x] Lojinha com saldo por turma, catálogo, estoque, entrega e estorno
- [x] Auditoria por turma para o professor com categorias, ícones e detalhes
- [x] Paletas e padrões de fundo com prévia e personalização por turma
- [ ] Piloto com rede da escola, modo projetor e teste de carga com 50 jogadores

## Revisão geral

Feita em 10/11/2026, antes da produção.

- [x] Banco padrão trocado para MySQL 8.4 no `.env.example`, no `compose.yaml` e na documentação
- [x] Migrations consolidadas: as alterações de tabela entraram nas migrations de criação. Banco local antigo precisa de `php artisan migrate:fresh --seed`
- [x] Plataforma do Composer fixada em PHP 8.3 e Laravel atualizado para 13.42
- [x] Professor só gera senha temporária para quem estuda apenas com ele. Contas de professor e da administração não entram como alunos
- [x] Trocar a senha encerra as sessões nos outros aparelhos
- [x] Remover uma alternativa mantém o gabarito, e o quiz não é publicado duas vezes com clique duplo
- [x] Turma arquivada não recebe respostas nem alterações de quiz
- [x] Diálogos de confirmação não fecham mais sozinhos nas telas ao vivo
- [x] Telas sem rolagem lateral de 320 a 1920px, inclusive com URLs e nomes longos sem espaço
- [x] Dados de demonstração com lojinha, votação, reflexão, quiz respondido e Se Pergunta

### Evidências

| Verificação | Resultado |
| --- | --- |
| `php artisan test` em SQLite, com PHP 8.4 e 8.3 | 156 testes, todos passando |
| `php artisan test` em MySQL 8.4 e PostgreSQL 17 | 156 testes, todos passando |
| `docker compose up -d mysql`, migrations e seed | Bancos criados e seed sem duplicar |
| Navegador, 320 a 1920px | Professor, aluna, administração, telas ao vivo e páginas públicas sem estouro horizontal |

## Aula interativa e IA

Feita em 13/12/2026, no branch `feat/aula-interativa-ia`.

- [x] Tour guiado na primeira visita de cada tela, para professor e aluno
- [x] Entrada na turma só com o código do professor, também pelo link de convite, com limite de tentativas
- [x] Mural com comentários, reações e publicação fixada, com limite de comentários por aluno
- [x] Formulários com escolha única, várias escolhas, resposta curta e dissertativa, só digitados, sem colar
- [x] Se Pergunta no estilo Kahoot: contagem, música e efeitos, cenas animadas, placar, pódio e pontos na lojinha
- [x] Lojinha com regras de pontos prontas, pontos rápidos, brindes e resgate só com a loja aberta pelo professor
- [x] Ferramentas: roleta de alunos, roleta livre, cronômetro, dado, placar de equipes, grupos, votação, reflexão e quiz ao vivo
- [x] Acompanhamento por aluno: atividades feitas ou não, acessos e o que fez na turma
- [x] IA (`gpt-6-luna`) para gerar perguntas de quiz e Se Pergunta a partir de um tema ou do arquivo da aula
- [x] Números e títulos dos jogos na fonte arredondada, para não confundir 5 com S nem 2 com 8

### Evidências

| Verificação | Resultado |
| --- | --- |
| `php artisan test` em SQLite | 269 testes, todos passando |
| `php artisan test` em MySQL 8.4 | 269 testes, todos passando |
| `npm run build` e `pint` | Concluídos |
| Navegador, 1280×800 | Professor: tour, IA no mural, formulário, lojinha, roleta e Se Pergunta até o pódio |
| Navegador, 375px | Aluna: tour, código errado e certo, formulário sem colar e Se Pergunta com som |
| Revisão de segurança | Sem falhas altas ou médias. Corrigidos: código adivinhado pelo convite, excesso de comentários e arquivo compactado grande |

### Pendências

- [ ] `php artisan test` em PostgreSQL 17 com as tabelas desta fase
- [ ] IA no editor de formulários

## SenaGo: moeda, ranking e ajustes finais

Feita em 14/12/2026, no branch `feat/aula-interativa-ia`.

- [x] Nome SenaGo em todas as telas, nova logo, ícone e favicon
- [x] SenaCoin como moeda da lojinha. O placar dos jogos continua em pontos
- [x] Saldo no canto da tela, página **Meus SenaCoins** e sininho que se atualiza sozinho a cada 10 segundos
- [x] **Dar SenaCoins** no topo da turma, com motivos prontos e outro valor
- [x] Quiz e formulário valem SenaCoins definidos pelo professor, na hora ou quando ele liberar
- [x] Publicação do mural que vale SenaCoins para quem curte e comenta
- [x] Post do mural escrito pela IA a partir do arquivo da aula, publicado só depois da revisão do professor
- [x] Encerrar turma deixa tudo só para leitura do aluno, com seção própria na lista, reabrir e excluir de vez
- [x] Dev Ranking opcional por turma, desligado no início, com nomes abreviados para os alunos
- [x] Sons 8-bit na roleta, dado, cronômetro, placar, quiz, formulários, lojinha e mural, com botão para desligar
- [x] Página em largura total, abas da turma numa linha só e números na fonte arredondada

### Evidências

| Verificação | Resultado |
| --- | --- |
| `php artisan test` em SQLite | 299 testes, todos passando |
| `php artisan test` em MySQL 8.4 | 299 testes, todos passando |
| `npm run build` e `pint` | Concluídos |
| Navegador, professor | Roleta (14 notas), dado e cronômetro (tique nos últimos segundos e alarme) tocando, botão de som silenciando tudo, Dev Ranking com a turma toda |
| Navegador, aluna | Saldo no canto, Dev Ranking só com a turma ligada, colegas abreviados e a própria posição |
| Navegador, IA | **Melhorar texto com IA** devolveu o rascunho revisado, depois de apontar `curl.cainfo` e `openssl.cafile` no `php.ini` local |

## Pedidos do áudio de 14/12/2026 e novo nome ZeraFase

Feita em 14/12/2026, no branch `feat/admin-relatorios-temas`.

- [x] Uma só conta de administração. Enquanto ela existir, ninguém mais vira administrador, nem pela tela nem pelo comando
- [x] A administração não cria turma nem conteúdo. Em cada turma ela vê Progresso, Alunos, Acessos e Auditoria, e pode encerrar, reabrir e excluir
- [x] Ao tornar alguém professor, a administração informa a área em que ele dá aula, e pode trocar depois
- [x] Relatório **Participação** em `/admin/participacao`: quem participa mais e quem participa menos, quem está sem acessar, quem não fez nenhuma atividade e um resumo por turma com o professor e a área, com filtros por turma e por área
- [x] Cada professor vê só as turmas que criou (já era assim)
- [x] Opção **Permitir copiar e colar nas respostas de texto** na configuração do formulário
- [x] Se Pergunta com Publicar e abrir, Abrir sala, Editar jogo, Voltar à partida, Finalizar partida e Ver respostas das partidas finalizadas
- [x] Mais 8 temas de turma: Computador dev, Redes, Biblioteca, Laboratório, Exatas, Gestão e negócios, Elétrica e Artes e design
- [x] Nome **ZeraFase** em todas as telas, com o logo em pixel art enviado pelo dono do projeto, o ícone do Z com a bandeira e o favicon. A chave do botão de som no navegador continua `senago:som`, para ninguém perder a escolha

### Evidências

| Verificação | Resultado |
| --- | --- |
| `php artisan test` em SQLite | 328 testes, todos passando |
| `npm run build` e `pint` | Concluídos |
| Navegador, administração | Logo novo no login e no menu, área informada para João e Renata, Participação filtrando por área, turma só com Progresso, Alunos, Acessos e Auditoria, sem Editar |
| Navegador, professor | Abrir sala, Finalizar partida na aba Se Pergunta e Ver respostas da partida finalizada. Copiar e colar ligado e salvo no formulário |
| Navegador, aluna | Aviso de copiar e colar liberado antes de começar e campos de texto sem bloqueio |

### Pendências

- [ ] `php artisan test` em MySQL 8.4 com as colunas novas (`forms.allow_paste` e `users.teaching_area`)
- [ ] Ao publicar, o cookie de sessão muda de nome junto com o app (`zerafase-session`). Quem estiver conectado entra de novo uma vez, a não ser que tenha marcado **Manter conectado** ou que o `.env` do servidor fixe `SESSION_COOKIE`
