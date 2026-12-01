<?php

namespace App\Domain\AI\Drivers;

use App\Domain\AI\Contracts\TextGenerator;
use App\Domain\AI\Exceptions\AiProviderException;
use Illuminate\Support\Facades\Http;
use Throwable;

/** OpenAI chat-completions driver (Module 10, docs 6.1). */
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
        } catch (Throwable) {
            throw AiProviderException::short('The AI provider did not answer the request.');
        }

        if (!$response->successful()) {
            throw AiProviderException::short('The AI provider rejected the request.');
        }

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
}
