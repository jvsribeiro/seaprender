<?php

namespace App\Enums;

enum PostType: string
{
    case Announcement = 'announcement';
    case Activity = 'activity';
    case Exercise = 'exercise';
    case Slide = 'slide';
    case Link = 'link';
    case Tip = 'tip';
    case Quiz = 'quiz';
    case Reflection = 'reflection';
    case Poll = 'poll';
    case Draw = 'draw';
    case Groups = 'groups';
    case LiveInvitation = 'live_invitation';
    case Form = 'form';
    case WordCloud = 'word_cloud';
    case ReviewCards = 'review_cards';
    case QuestionBox = 'question_box';

    public function label(): string
    {
        return match ($this) {
            self::Announcement => 'Aviso',
            self::Activity => 'Atividade',
            self::Exercise => 'Exercício',
            self::Slide => 'Slide',
            self::Link => 'Link',
            self::Tip => 'Dica da matéria',
            self::Quiz => 'Quiz',
            self::Reflection => 'Reflexão da aula',
            self::Poll => 'Votação',
            self::Draw => 'Sorteio',
            self::Groups => 'Grupos',
            self::LiveInvitation => 'Partida ao vivo',
            self::Form => 'Formulário',
            self::WordCloud => 'Nuvem de palavras',
            self::ReviewCards => 'Cartões de revisão',
            self::QuestionBox => 'Caixa de dúvidas',
        };
    }

    public function sprite(): string
    {
        return match ($this) {
            self::Announcement, self::Quiz, self::Draw => 'star',
            self::Activity, self::LiveInvitation => 'trophy',
            self::Groups => 'users',
            self::Exercise, self::Link, self::Poll => 'coin',
            self::Slide, self::Reflection => 'chest',
            self::Form => 'clipboard',
            self::Tip => 'bulb',
            self::WordCloud => 'words',
            self::ReviewCards => 'cards',
            self::QuestionBox => 'question',
        };
    }

    /**
     * One-line explanation shown to the teacher in the mural composer.
     */
    public function hint(): string
    {
        return match ($this) {
            self::Announcement => 'Um recado rápido para a turma.',
            self::Activity => 'Uma tarefa com data de entrega.',
            self::Exercise => 'Prática para fixar o conteúdo.',
            self::Slide => 'O arquivo ou o link da apresentação da aula.',
            self::Link => 'Um site, vídeo ou material externo.',
            self::Tip => 'Um texto curto que ajuda a entender e a lembrar de um assunto da aula.',
            default => '',
        };
    }

    /**
     * Component where the students answer on the mural itself, or null when the post takes no answers there.
     */
    public function participation(): ?string
    {
        return match ($this) {
            self::Reflection, self::Poll => 'classrooms.participation',
            self::WordCloud => 'classrooms.word-cloud',
            self::ReviewCards => 'classrooms.review-cards',
            self::QuestionBox => 'classrooms.question-box',
            default => null,
        };
    }

    /**
     * Whether the teacher may choose if the post counts as an activity. Results and invitations have nothing to do
     * in them, and nobody is expected to have a question.
     */
    public function canCountAsActivity(): bool
    {
        return ! in_array($this, [self::Draw, self::Groups, self::LiveInvitation, self::QuestionBox], true);
    }

    /**
     * Whether a new post of this type counts as an activity when the teacher does not choose.
     */
    public function countsAsActivityByDefault(): bool
    {
        return in_array($this, [self::Activity, self::Exercise, self::Quiz, self::Form, self::Reflection, self::Poll, self::WordCloud, self::ReviewCards], true);
    }

    /**
     * Whether the student says when the activity is done. The other types know it from the answer they receive.
     */
    public function isCheckedOffByStudent(): bool
    {
        return in_array($this, self::writable(), true);
    }

    /**
     * Post types available in the general mural composer.
     *
     * @return list<self>
     */
    public static function writable(): array
    {
        return [self::Announcement, self::Activity, self::Exercise, self::Slide, self::Link, self::Tip];
    }
}
