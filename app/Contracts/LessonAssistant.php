<?php

namespace App\Contracts;

use App\Support\Ai\AssistantException;
use App\Support\Ai\LessonMaterial;

/**
 * AI helper for teachers. Everything it returns is a draft the teacher reviews before publishing.
 */
interface LessonAssistant
{
    /**
     * Whether an AI provider is connected.
     */
    public function isAvailable(): bool;

    /**
     * Draft multiple-choice questions from the teacher's request and, optionally, the lesson file.
     *
     * @return list<array{prompt: string, options: list<string>, correct: int, explanation: string}>
     *
     * @throws AssistantException
     */
    public function questions(string $instructions, int $count, ?LessonMaterial $material = null): array;

    /**
     * Draft a mural post that presents the lesson file to the class. The teacher reviews it and publishes.
     *
     * @return array{title: string, body: string}
     *
     * @throws AssistantException
     */
    public function post(string $instructions, LessonMaterial $material): array;

    /**
     * Draft a study tip for the mural from what the teacher says about the subject, the lesson file or both.
     *
     * @return array{title: string, body: string}
     *
     * @throws AssistantException
     */
    public function tip(string $subject, ?LessonMaterial $material = null): array;

    /**
     * Draft review cards, with a question or a term on the front and the answer on the back.
     *
     * @return list<array{front: string, back: string}>
     *
     * @throws AssistantException
     */
    public function cards(string $subject, int $count, ?LessonMaterial $material = null): array;

    /**
     * Rewrite a mural draft so it reads clearly for the class, without adding facts.
     *
     * @throws AssistantException
     */
    public function enrich(string $title, string $draft): string;
}
