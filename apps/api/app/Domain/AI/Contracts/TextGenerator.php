<?php

namespace App\Domain\AI\Contracts;

/**
 * Text generation driver. A later provider (e.g. Gemini) is a new
 * class implementing this interface — nothing else changes.
 *
 * @return array{text: string, model: string|null, tokens: int|null}
 */
interface TextGenerator
{
    /** Provider key stored in ai_generations.provider ('stub'|'openai'). */
    public function key(): string;

    public function generate(string $prompt, string $tone, string $length): array;
}
