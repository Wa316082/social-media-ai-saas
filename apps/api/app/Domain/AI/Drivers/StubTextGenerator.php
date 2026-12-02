<?php

namespace App\Domain\AI\Drivers;

use App\Domain\AI\Contracts\TextGenerator;

/**
 * Dev-only stub driver (Module 10). Deterministic and template-based:
 * it reshapes the prompt into a short draft with a tone-appropriate
 * opener — it never pretends to be real AI. The output carries a
 * "[Stub draft]" marker and the generation row is is_test=true, so a
 * stub draft can never be mistaken for model output.
 */
final class StubTextGenerator implements TextGenerator
{
    public function key(): string
    {
        return 'stub';
    }

    public function generate(string $prompt, string $tone, string $length): array
    {
        $prompt = trim($prompt);

        $opener = match ($tone) {
            'professional' => 'Here is a professional take on your idea:',
            'playful' => 'Here is a playful spin on your idea:',
            default => 'Here is a friendly draft based on your idea:',
        };

        $body = $length === 'short'
            ? mb_substr($prompt, 0, 140)
            : mb_substr($prompt, 0, 280);

        $closer = match ($tone) {
            'professional' => 'Let us know what you think — your feedback shapes what comes next.',
            'playful' => 'What do you think? Drop a comment and let us know!',
            default => 'What do you think? Let us know in the comments!',
        };

        $text = $opener."\n\n".$body."\n\n".$closer."\n\n[Stub draft — AI provider not connected]";

        return [
            'text' => $text,
            'model' => null,
            'tokens' => null,
        ];
    }
}
