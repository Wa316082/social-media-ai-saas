<?php

namespace App\Domain\AI\Drivers;

use App\Domain\AI\Contracts\TextGenerator;
use App\Domain\AI\Exceptions\AiProviderException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Gemini text driver (Module 10.1, docs 6.1). Free tier via Google
 * AI Studio — no credit card. Key is sent as the `x-goog-api-key`
 * header, never in the URL, and never appears in a stored error.
 *
 * Default model gemini-3.8-flash: verified 2026-12-02 against
 * Google's Gemini API pricing/free-tier lists — stable, newest
 * Flash, free of charge on Standard, the model Google names for new
 * projects. gemini-2.5-flash is NOT the default: it is deprecated
 * (requests route to gemini-3.5-flash-lite from 2026-12-01) and
 * restricted to users who actively used the 2.5 models before.
 */
final class GeminiTextGenerator implements TextGenerator
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $urlPattern,
    ) {}

    public static function fromConfig(): ?self
    {
        $key = (string) (config('ai.gemini.api_key') ?? '');

        if ($key === '') {
            return null;
        }

        return new self(
            $key,
            (string) (config('ai.gemini.model') ?? 'gemini-3.8-flash'),
            (string) (config('ai.gemini.url') ?? 'https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent'),
        );
    }

    public function key(): string
    {
        return 'gemini';
    }

    public function generate(string $prompt, string $tone, string $length): array
    {
        $maxTokens = $length === 'short' ? 200 : 500;

        // Same instruction shape as the OpenAI driver (system prompt +
        // user prompt), flattened into one text part — Gemini's
        // generateContent takes contents, not chat roles.
        $text = "You are a social media copywriter. Write a {$tone} post"
            .($length === 'short' ? ' of one or two sentences.' : ' of three to five sentences.')
            .' Return only the post text, no preamble.'
            ."\n\n".$prompt;

        $url = str_replace('{model}', $this->model, $this->urlPattern);

        try {
            $response = Http::timeout(30)
                ->withHeader('x-goog-api-key', $this->apiKey)
                ->post($url, [
                    'contents' => [
                        ['parts' => [['text' => $text]]],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.9,
                        'maxOutputTokens' => $maxTokens,
                    ],
                ]);
        } catch (Throwable) {
            throw AiProviderException::short('The AI provider did not answer the request.');
        }

        if ($response->status() === 429) {
            throw AiProviderException::rateLimited('Gemini free-tier limit reached — wait a minute and try again.');
        }

        if (in_array($response->status(), [400, 401, 403], true)) {
            throw AiProviderException::short('Gemini rejected the request — check GEMINI_API_KEY / GEMINI_TEXT_MODEL.');
        }

        if (!$response->successful()) {
            throw AiProviderException::short('The AI provider rejected the request.');
        }

        $parts = $response->json('candidates.0.content.parts') ?? [];
        $text = '';

        if (is_array($parts)) {
            foreach ($parts as $part) {
                if (is_array($part) && is_string($part['text'] ?? null)) {
                    $text .= $part['text'];
                }
            }
        }

        if (trim($text) === '') {
            throw AiProviderException::short('The AI provider returned an empty response.');
        }

        $usage = $response->json('usageMetadata') ?? [];
        $promptTokens = is_int($usage['promptTokenCount'] ?? null) ? $usage['promptTokenCount'] : null;
        $candidateTokens = is_int($usage['candidatesTokenCount'] ?? null) ? $usage['candidatesTokenCount'] : null;
        $tokens = $promptTokens === null && $candidateTokens === null
            ? null
            : ($promptTokens ?? 0) + ($candidateTokens ?? 0);

        return [
            'text' => trim($text),
            'model' => $this->model,
            'tokens' => $tokens,
        ];
    }
}
