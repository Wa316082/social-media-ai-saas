<?php

return [

    /*
    |--------------------------------------------------------------------------
    | AI text generation (Module 10, docs 6.1)
    |--------------------------------------------------------------------------
    |
    | Three drivers behind App\Domain\AI\Contracts\TextGenerator,
    | resolved in AiGenerationService in this order:
    |
    | - stub: a deterministic template draft, dev-only. Enabled only when
    |   AI_STUB is true AND APP_ENV is `local` or `testing` (see
    |   App\Support\AiStub::enabled(), mirroring TestPayments) — a true
    |   flag in production is silently OFF and the stub can never answer
    |   there. Its output is plainly labelled a stub draft. While the
    |   stub is on it ALWAYS wins — set AI_STUB=false to use a real key.
    | - gemini: generateContent at
    |   https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent,
    |   key sent as the `x-goog-api-key` header. Free tier via Google
    |   AI Studio (no credit card). Default model gemini-3.8-flash:
    |   verified 2026-12-02 against Google's Gemini API pricing /
    |   free-tier lists — stable, newest Flash, free of charge on
    |   Standard, the model Google names for new projects.
    |   gemini-2.5-flash is NOT the default: deprecated, requests route
    |   to gemini-3.5-flash-lite from 2026-12-01, and access is limited
    |   to users who actively used the 2.5 models before. Rate limits
    |   are per-project in AI Studio (Google no longer publishes
    |   per-model numbers); recent reports put Flash around 5
    |   requests/minute and ~20/day — expect 429s on heavy testing.
    |   Failures surface the provider's own error message in the
    |   response and in storage/logs/laravel.log (never the key), so
    |   a 404 names the model instead of answering "provider
    |   rejected". That surfacing landed for the Gemini text driver
    |   in the 2026-12-02 fix and for the OpenAI text driver in
    |   Module 11 Phase 1 — both parse the provider's error body,
    |   log status + provider message, and include both in the
    |   502/429 answer.
    | - openai: chat completions at https://api.openai.com/v1/chat/completions.
    |   Needs OPENAI_API_KEY; without any key the endpoint answers 422
    |   "AI text generation is not configured" instead of a 500. Model
    |   defaults to gpt-4o-mini (OPENAI_TEXT_MODEL).
    |
    */
    'stub' => filter_var(env('AI_STUB', false), FILTER_VALIDATE_BOOLEAN),

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_TEXT_MODEL', 'gemini-3.8-flash'),
        'url' => 'https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent',
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_TEXT_MODEL', 'gpt-4o-mini'),
        'url' => 'https://api.openai.com/v1/chat/completions',
    ],
];
