<?php

namespace App\Domain\AI\Exceptions;

use RuntimeException;

/** The AI provider call failed (network, bad response, provider error). */
final class AiProviderException extends RuntimeException
{
    public static function short(string $message): self
    {
        return new self(mb_substr(trim($message) !== '' ? $message : 'The AI provider could not complete this request.', 0, 200));
    }
}
