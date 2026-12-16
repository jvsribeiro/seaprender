<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['actor_id', 'classroom_id', 'action', 'subject_type', 'subject_id', 'metadata', 'ip_address'])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'auth.login' => 'Entrou no sistema',
        'auth.failed' => 'Errou a senha',
        'classroom.viewed' => 'Abriu a turma',
        'classroom.created' => 'Turma criada',
        'classroom.updated' => 'Turma editada',
        'classroom.status_changed' => 'Situação da turma alterada',
        'classroom.code_regenerated' => 'Código da turma trocado',
        'classroom.ai_used' => 'Usou a IA do professor',
        'classroom.deleted' => 'Turma excluída',
        'classroom.ranking_on' => 'Ligou o Ranking',
        'classroom.ranking_off' => 'Desligou o Ranking',
        'enrollment.joined' => 'Entrou na turma com o código',
        'enrollment.requested' => 'Solicitou inscrição na turma',
        'enrollment.approved' => 'Aprovou a inscrição',
        'enrollment.rejected' => 'Recusou a inscrição',
        'enrollment.added' => 'Aluno matriculado',
        'enrollment.removed' => 'Aluno removido',
        'enrollment.imported' => 'Importação de alunos',
        'post.published' => 'Publicou no mural',
        'post.removed' => 'Removeu do mural',
        'post.downloaded' => 'Baixou um arquivo',
        'post.comment_removed' => 'Apagou um comentário',
        'post.activity_on' => 'Passou a contar uma publicação como atividade',
        'post.activity_off' => 'Deixou de contar uma publicação como atividade',
        'post.activity_done' => 'Marcou uma atividade como feita',
        'post.activity_undone' => 'Desmarcou uma atividade feita',
        'quiz.saved' => 'Salvou um quiz',
        'quiz.published' => 'Publicou um quiz',
        'quiz.answered' => 'Respondeu um quiz',
        'quiz.removed' => 'Excluiu um quiz',
        'form.saved' => 'Salvou um formulário',
        'form.published' => 'Publicou um formulário',
        'form.closed' => 'Encerrou um formulário',
        'form.removed' => 'Excluiu um formulário',
        'form.answered' => 'Respondeu um formulário',
        'user.role_changed' => 'Perfil alterado',
        'user.teaching_area_changed' => 'Área do professor alterada',
        'user.password_reset' => 'Senha temporária gerada',
        'user.password_changed' => 'Trocou a senha',
        'user.deleted' => 'Conta excluída',
        'user.assistant_on' => 'Ligou a própria IA',
        'user.assistant_off' => 'Desligou a própria IA',
        'settings.email_confirmation_on' => 'Ligou a confirmação de e-mail',
        'settings.email_confirmation_off' => 'Desligou a confirmação de e-mail',
        'settings.assistant_on' => 'Ligou a IA dos professores',
        'settings.assistant_off' => 'Desligou a IA dos professores',
        'post.reflection_submitted' => 'Enviou uma reflexão',
        'post.poll_voted' => 'Votou em uma votação',
        'post.words_sent' => 'Participou de uma nuvem de palavras',
        'post.word_removed' => 'Tirou uma palavra da nuvem',
        'post.cards_reviewed' => 'Terminou os cartões de revisão',
        'post.question_sent' => 'Enviou uma dúvida',
        'post.question_answered' => 'Respondeu uma dúvida',
        'post.question_removed' => 'Apagou uma dúvida',
        'post.participation_closed' => 'Encerrou uma participação',
        'reward.created' => 'Publicou um brinde',
        'reward.updated' => 'Alterou a disponibilidade de um brinde',
        'reward.points_awarded' => 'Concedeu SenaCoins',
        'reward.redeemed' => 'Solicitou um resgate',
        'reward.delivered' => 'Confirmou a entrega do brinde',
        'reward.cancelled' => 'Cancelou um resgate',
        'reward.shop_opened' => 'Liberou os resgates da lojinha',
        'reward.shop_closed' => 'Fechou os resgates da lojinha',
        'reward.rules_updated' => 'Alterou os SenaCoins padrão',
        'points.configured' => 'Definiu os SenaCoins de uma atividade',
        'points.released' => 'Deu os SenaCoins de uma atividade',
        'reward.presets_updated' => 'Alterou os motivos prontos',
        'lesson.drawn' => 'Sorteou um aluno',
        'lesson.teams_drawn' => 'Sorteou grupos',
        'trail.aptitudes_saved' => 'Definiu as aptidões da turma',
        'trail.assessed' => 'Avaliou um aluno',
        'trail.assessment_updated' => 'Corrigiu uma avaliação',
        'trail.assessment_removed' => 'Apagou uma avaliação',
        'trail.finished' => 'Entregou um relatório final',
        'trail.final_updated' => 'Corrigiu um relatório final',
        'trail.reopened' => 'Reabriu a trilha de um aluno',
        'trail.acknowledged' => 'Confirmou que leu uma devolutiva',
        'live_quiz.opened' => 'Abriu a sala do quiz ao vivo',
        'live_quiz.started' => 'Começou o quiz ao vivo',
        'live_quiz.finished' => 'Encerrou o quiz ao vivo',
        'live_quiz.game_saved' => 'Salvou um jogo do Se Pergunta',
        'live_quiz.points_released' => 'Deu os SenaCoins de uma partida',
        'live_quiz.answers_published' => 'Mostrou o gabarito de uma partida',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
