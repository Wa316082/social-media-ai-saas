<?php

namespace App\Domain\Social\Exceptions;

use RuntimeException;

/**
 * A provider-side failure (bad code, denied scopes, expired token,
 * provider outage). The message is always short, human-readable and
 * free of tokens, secrets and provider response bodies — it is safe to
 * store as SocialAccount::$last_error and to surface in a redirect.
 */
final class SocialProviderException extends RuntimeException
{
    public static function short(string $message): self
    {
        return new self(mb_substr(trim($message) !== '' ? $message : 'The provider could not complete this request.', 0, 200));
    }
}
