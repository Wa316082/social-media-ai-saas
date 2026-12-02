<?php

namespace App\Support;

/**
 * Single place that decides whether the dev-only AI stub is on.
 *
 * Mirrors App\Support\TestPayments exactly: ON only when the AI_STUB
 * flag is true AND the app runs in `local` or `testing`. A true flag
 * in production is silently OFF — the stub can never answer there,
 * and without a Gemini or OpenAI key the endpoint answers 422 instead.
 */
final class AiStub
{
    public static function enabled(): bool
    {
        return (bool) config('ai.stub')
            && app()->environment('local', 'testing');
    }
}
