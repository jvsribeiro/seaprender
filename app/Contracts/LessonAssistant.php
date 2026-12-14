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
     * Rewrite a mural draft so it reads clearly for the class, without adding facts.
     *
     * @throws AssistantException
     */
    public function enrich(string $title, string $draft): string;
}
