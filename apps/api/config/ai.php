<?php

return [

    /*
    |--------------------------------------------------------------------------
    | AI text generation (Module 10, docs 6.1)
    |--------------------------------------------------------------------------
    |
    | Two drivers behind App\Domain\AI\Contracts\TextGenerator:
    |
    | - stub: a deterministic template draft, dev-only. Enabled only when
    |   AI_STUB is true AND APP_ENV is `local` or `testing` (see
    |   App\Support\AiStub::enabled(), mirroring TestPayments) — a true
    |   flag in production is silently OFF and the stub can never answer
    |   there. Its output is plainly labelled a stub draft.
    | - openai: chat completions at https://api.openai.com/v1/chat/completions.
    |   Needs OPENAI_API_KEY; without it the endpoint answers 422 "AI text
    |   generation is not configured" instead of a 500. Model defaults to
    |   gpt-4o-mini (OPENAI_TEXT_MODEL).
    |
    | A Gemini driver is a later slice: add a driver implementing
    | TextGenerator and wire it in AiGenerationService — the interface
    | already makes that a one-driver change.
    |
    */
    'stub' => filter_var(env('AI_STUB', false), FILTER_VALIDATE_BOOLEAN),

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_TEXT_MODEL', 'gpt-4o-mini'),
        'url' => 'https://api.openai.com/v1/chat/completions',
    ],
];
