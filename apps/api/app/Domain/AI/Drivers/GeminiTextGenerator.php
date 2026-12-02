<?php

namespace App\Domain\AI\Drivers;

use App\Domain\AI\Contracts\TextGenerator;
use App\Domain\AI\Exceptions\AiProviderException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
 *
 * Error passthrough (2026-12-02 fix): Google's real reply is no
 * longer swallowed. A 404 names the model and points at the model
 * list, a Google 5xx is reported as temporary, and any other
 * failure carries Google's own error.message. Every failure is
 * also logged to storage/logs/laravel.log (status + Google's
 * message only — never the API key or the prompt) so the cause can
 * be read from the server without a curl test.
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
        } catch (Throwable $e) {
            Log::warning('Gemini generateContent request failed', [
                'model' => $this->model,
                'error' => $e->getMessage(),
            ]);

            throw AiProviderException::short('The AI provider did not answer the request.');
        }

        if ($response->successful()) {
            return $this->parseSuccess($response);
        }

        $status = $response->status();
        $googleMessage = $this->googleMessage($response);
        $googleStatus = $response->json('error.status');

        Log::warning('Gemini generateContent failed', [
            'status' => $status,
            'model' => $this->model,
            'error_status' => is_string($googleStatus) ? $googleStatus : null,
            'error_message' => $googleMessage,
        ]);

        if ($status === 429) {
            throw AiProviderException::rateLimited('Gemini free-tier limit reached — wait a minute and try again.');
        }

        if (in_array($status, [400, 401, 403], true)) {
            throw AiProviderException::short(
                'Gemini rejected the request — check GEMINI_API_KEY / GEMINI_TEXT_MODEL.'
                .($googleMessage !== null ? " Google said: {$googleMessage}" : '')
            );
        }

        if ($status === 404) {
            throw AiProviderException::short(
                $googleMessage !== null
                    ? "Gemini: model '{$this->model}' not found — {$googleMessage}"
                    : "Gemini: model '{$this->model}' was not found for this API key — check GEMINI_TEXT_MODEL against the models your key can use, or try gemini-3.5-flash-lite."
            );
        }

        if (in_array($status, [500, 502, 503, 504], true)) {
            throw AiProviderException::short(
                "Gemini returned a temporary server error (HTTP {$status}) — try Generate again in a minute."
                .($googleMessage !== null ? " Google said: {$googleMessage}" : '')
            );
        }

        throw AiProviderException::short(
            "Gemini rejected the request (HTTP {$status})"
            .($googleMessage !== null ? ": {$googleMessage}" : '.')
        );
    }

    /** @return array{text: string, model: string, tokens: int|null} */
    private function parseSuccess(Response $response): array
    {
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

    /**
     * Google's error.message from the response body, sanitised:
     * single-line and capped so the user-facing message (truncated
     * to 200 chars by AiProviderException) stays readable. Returns
     * null when Google sent no message, or when the message somehow
     * contains the API key — the key must never reach a response.
     */
    private function googleMessage(Response $response): ?string
    {
        $message = $response->json('error.message');

        if (!is_string($message) || trim($message) === '') {
            return null;
        }

        $message = (string) preg_replace('/\s+/', ' ', trim($message));

        if ($message === '') {
            return null;
        }

        if ($this->apiKey !== '' && str_contains($message, $this->apiKey)) {
            return null;
        }

        return mb_substr($message, 0, 90);
    }
}
