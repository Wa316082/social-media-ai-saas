<?php

namespace App\Domain\AI\Exceptions;

use RuntimeException;

/** The AI provider call failed (network, bad response, provider error). */
final class AiProviderException extends RuntimeException
{
    /**
     * HTTP status the controller should answer with. 502 for a generic
     * provider failure; 429 for a rate/quota limit (Gemini free tier).
     */
    public readonly int $status;

    public function __construct(string $message, int $status = 502)
    {
        $this->status = $status;
        parent::__construct(mb_substr(trim($message) !== '' ? $message : 'The AI provider could not complete this request.', 0, 200));
    }

    public static function short(string $message): self
    {
        return new self($message, 502);
    }

    public static function rateLimited(string $message): self
    {
        return new self($message, 429);
    }
}
