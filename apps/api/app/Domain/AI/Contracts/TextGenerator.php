<?php

namespace App\Domain\AI\Contracts;

/**
 * Text generation driver. A later provider (e.g. Groq) is a new
 * class implementing this interface — nothing else changes.
 *
 * @return array{text: string, model: string|null, tokens: int|null}
 */
interface TextGenerator
{
    /** Provider key stored in ai_generations.provider ('stub'|'gemini'|'openai'). */
    public function key(): string;

    public function generate(string $prompt, string $tone, string $length): array;
}
