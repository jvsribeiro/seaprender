<?php

namespace App\Livewire\Classrooms;

use App\Actions\Posts\PublishPost;
use App\Contracts\LessonAssistant;
use App\Enums\PostType;
use App\Models\Classroom;
use App\Support\Ai\AssistantAccess;
use App\Support\Ai\LessonMaterial;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Where the teacher writes a deck of review cards, alone or from an AI draft, and publishes it on the mural.
 */
class ReviewCardsEditor extends Component
{
    use AsksAssistant, WithFileUploads;

    public const MIN_CARDS = 2;

    public const MAX_CARDS = 20;

    #[Locked]
    public Classroom $classroom;

    public string $deckTitle = '';

    /** @var list<array{front: string, back: string}> */
    public array $cards = [];

    public bool $deckCounts = true;

    public string $deckSubject = '';

    public string $deckSize = '8';

    /** @var UploadedFile|null Lesson file the AI reads to write the cards. It is never published. */
    public $deckFile = null;

    public function mount(Classroom $classroom): void
    {
        Gate::authorize('manage', $classroom);

        $this->classroom = $classroom;
        $this->cards = array_fill(0, 3, ['front' => '', 'back' => '']);
    }

    public function addCard(): void
    {
        if (count($this->cards) < self::MAX_CARDS) {
            $this->cards[] = ['front' => '', 'back' => ''];
        }
    }

    public function removeCard(int $index): void
    {
        unset($this->cards[$index]);

        $this->cards = array_values($this->cards);
        $this->resetErrorBag();
    }

    /**
     * Add cards written by the AI after the ones the teacher already has.
     */
    public function draftCards(LessonAssistant $assistant): void
    {
        $this->authorizeAssistant();

        $data = $this->validate([
            'cards' => ['array', 'max:'.self::MAX_CARDS],
            'cards.*' => ['array:front,back'],
            'deckSubject' => ['nullable', 'required_without:deckFile', 'string', 'max:1000'],
            'deckSize' => ['required', 'integer', 'between:'.self::MIN_CARDS.','.self::MAX_CARDS],
            'deckFile' => ['nullable', ...self::lessonFileRules()],
        ], [
            'deckSubject.required_without' => 'Fale sobre o assunto ou escolha o arquivo da aula.',
            'deckFile.extensions' => 'A IA lê PDF, Word (.docx), PowerPoint (.pptx) ou arquivo de texto.',
        ], ['deckSubject' => 'assunto', 'deckSize' => 'quantidade de cartões', 'deckFile' => 'arquivo']);

        $written = $this->writtenCards();
        $room = self::MAX_CARDS - count($written);

        if ($room < 1) {
            $this->addError('deckDraft', 'O limite é de '.self::MAX_CARDS.' cartões. Remova algum antes de pedir mais.');

            return;
        }

        $drafted = $this->askAssistant(fn (): array => $assistant->cards(
            $this->deckSubject,
            min((int) $data['deckSize'], $room),
            $this->deckFile ? LessonMaterial::fromUpload($this->deckFile) : null,
        ), 'deckDraft', 'cartões de revisão');

        if ($drafted === null) {
            return;
        }

        $this->cards = [...$written, ...array_slice($drafted, 0, $room)];
        $this->removeDeckFile();
        $this->reset('deckSubject');
        $this->dispatch('toast', message: count($drafted) === 1 ? '1 cartão pronto. Revise antes de publicar.' : count($drafted).' cartões prontos. Revise antes de publicar.');
    }

    public function removeDeckFile(): void
    {
        $this->deckFile?->delete();
        $this->reset('deckFile');
    }

    public function publish(PublishPost $publishPost): void
    {
        Gate::authorize('manage', $this->classroom);

        $this->validate([
            'deckTitle' => ['required', 'string', 'max:160'],
            'cards' => ['array', 'max:'.self::MAX_CARDS],
            'cards.*' => ['array:front,back'],
            'cards.*.front' => ['nullable', 'required_with:cards.*.back', 'string', 'max:200'],
            'cards.*.back' => ['nullable', 'required_with:cards.*.front', 'string', 'max:400'],
        ], [
            'cards.*.front.required_with' => 'Escreva a frente deste cartão.',
            'cards.*.back.required_with' => 'Escreva o verso deste cartão.',
        ], ['deckTitle' => 'título', 'cards' => 'cartões', 'cards.*.front' => 'frente', 'cards.*.back' => 'verso']);

        $cards = $this->writtenCards();

        if (count($cards) < self::MIN_CARDS) {
            throw ValidationException::withMessages(['cards' => 'Escreva pelo menos '.self::MIN_CARDS.' cartões, com frente e verso.']);
        }

        $publishPost->handle(Auth::user(), $this->classroom->refresh(), [
            'type' => PostType::ReviewCards,
            'title' => $this->deckTitle,
            'cards' => $cards,
            'counts_as_activity' => $this->deckCounts,
        ]);

        $this->dispatch('toast', message: 'Cartões publicados no mural.');
        $this->redirect(route('classrooms.show', $this->classroom), navigate: true);
    }

    public function render(AssistantAccess $access): View
    {
        Gate::authorize('manage', $this->classroom);

        return view('livewire.classrooms.review-cards-editor', ['aiAvailable' => $access->allows(Auth::user())]);
    }

    /**
     * Cards with something written, without the rows the teacher left blank.
     *
     * @return list<array{front: string, back: string}>
     */
    private function writtenCards(): array
    {
        return collect($this->cards)
            ->map(fn (array $card): array => ['front' => trim((string) ($card['front'] ?? '')), 'back' => trim((string) ($card['back'] ?? ''))])
            ->reject(fn (array $card): bool => $card['front'].$card['back'] === '')
            ->values()->all();
    }
}
