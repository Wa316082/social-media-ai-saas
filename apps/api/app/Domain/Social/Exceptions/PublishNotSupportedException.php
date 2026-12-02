<?php

namespace App\Domain\Social\Exceptions;

use RuntimeException;

/**
 * Publishing to this provider is not built yet. The job turns this into
 * a failed target with this message — a target can never be marked
 * published for an unsupported provider.
 */
final class PublishNotSupportedException extends RuntimeException
{
    public static function forProvider(string $label): self
    {
        return new self("Publishing to {$label} is not supported yet.");
    }
}
