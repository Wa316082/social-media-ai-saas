<?php

namespace App\Domain\AI\Drivers;

use App\Domain\AI\Contracts\TextGenerator;
use App\Domain\AI\Exceptions\AiProviderException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * OpenAI chat-completions driver (Module 10, docs 6.1).
 *
 * Error passthrough (Module 11 slice 2, mirroring the 2026-12-02
 * Gemini fix): OpenAI's real reply is no longer swallowed into a
 * generic "provider rejected". A 401 names the key/model to check, a
 * 429 keeps its rate-limit status, a 5xx is reported as temporary,
 * and any other failure carries OpenAI's own error.message. Every
 * failure is logged (status + OpenAI's message only — never the key
 * or the prompt) so the cause can be read from the server.
 */
final class OpenAiTextGenerator implements TextGenerator
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $url,
    ) {}

    public static function fromConfig(): ?self
    {
        $key = (string) (config('ai.openai.api_key') ?? '');

        if ($key === '') {
            return null;
        }

        return new self(
            $key,
            (string) (config('ai.openai.model') ?? 'gpt-4o-mini'),
            (string) (config('ai.openai.url') ?? 'https://api.openai.com/v1/chat/completions'),
        );
    }

    public function key(): string
    {
        return 'openai';
    }

    public function generate(string $prompt, string $tone, string $length): array
    {
        $maxTokens = $length === 'short' ? 200 : 500;

        try {
            $response = Http::timeout(30)
                ->withToken($this->apiKey)
                ->post($this->url, [
                    'model' => $this->model,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => "You are a social media copywriter. Write a {$tone} post"
                                .($length === 'short' ? ' of one or two sentences.' : ' of three to five sentences.')
                                .' Return only the post text, no preamble.',
                        ],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'max_tokens' => $maxTokens,
                ]);
        } catch (Throwable $e) {
            Log::warning('OpenAI chat completions request failed', [
                'model' => $this->model,
                'error' => $e->getMessage(),
            ]);

            throw AiProviderException::short('The AI provider did not answer the request.');
        }

        if ($response->successful()) {
            $text = $response->json('choices.0.message.content');

            if (!is_string($text) || trim($text) === '') {
                throw AiProviderException::short('The AI provider returned an empty response.');
            }

            $usage = $response->json('usage.total_tokens');

            return [
                'text' => trim($text),
                'model' => $this->model,
                'tokens' => is_int($usage) ? $usage : null,
            ];
        }

        $status = $response->status();
        $providerMessage = $this->providerMessage($response);

        Log::warning('OpenAI chat completions failed', [
            'status' => $status,
            'model' => $this->model,
            'error_message' => $providerMessage,
        ]);

        if ($status === 429) {
            throw AiProviderException::rateLimited('OpenAI rate limit reached — wait a minute and try again.');
        }

        if (in_array($status, [400, 401, 403], true)) {
            throw AiProviderException::short(
                'OpenAI rejected the request — check OPENAI_API_KEY / OPENAI_TEXT_MODEL.'
                .($providerMessage !== null ? " OpenAI said: {$providerMessage}" : '')
            );
        }

        if ($status === 404) {
            throw AiProviderException::short(
                $providerMessage !== null
                    ? "OpenAI: model '{$this->model}' not found — {$providerMessage}"
                    : "OpenAI: model '{$this->model}' was not found — check OPENAI_TEXT_MODEL."
            );
        }

        if (in_array($status, [500, 502, 503, 504], true)) {
            throw AiProviderException::short(
                "OpenAI returned a temporary server error (HTTP {$status}) — try Generate again in a minute."
                .($providerMessage !== null ? " OpenAI said: {$providerMessage}" : '')
            );
        }

        throw AiProviderException::short(
            "OpenAI rejected the request (HTTP {$status})"
            .($providerMessage !== null ? ": {$providerMessage}" : '.')
        );
    }

    /**
     * OpenAI's error.message from the response body, sanitised:
     * single-line and capped so the user-facing message (truncated
     * to 200 chars by AiProviderException) stays readable. Returns
     * null when OpenAI sent no message, or when the message somehow
     * contains the API key — the key must never reach a response.
     */
    private function providerMessage(Response $response): ?string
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
