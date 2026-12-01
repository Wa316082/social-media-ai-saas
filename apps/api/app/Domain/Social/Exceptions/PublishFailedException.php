<?php

namespace App\Domain\Social\Exceptions;

use RuntimeException;

/**
 * A publish attempt failed at the provider. The message is always short
 * and free of tokens, secrets and provider response bodies — it is safe
 * to store as PostTarget::$error and to show in the UI.
 */
final class PublishFailedException extends RuntimeException
{
    public function __construct(
        string $message,
        /** True when the provider says the token is expired/invalid. */
        public readonly bool $isTokenExpired = false,
    ) {
        parent::__construct(mb_substr(trim($message) !== '' ? $message : 'The provider could not publish this post.', 0, 200));
    }

    public static function tokenExpired(): self
    {
        return new self('Token expired — reconnect your account', true);
    }

    public static function short(string $message): self
    {
        return new self($message);
    }
}
