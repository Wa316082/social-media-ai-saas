<?php

namespace App\Domain\Social\Data;

use Carbon\CarbonImmutable;

/** Token set returned by a provider token endpoint. No secrets leave here except into the encrypted model casts. */
final readonly class SocialTokens
{
    public function __construct(
        public string $accessToken,
        public ?string $refreshToken = null,
        public ?string $tokenType = null,
        /** Seconds until the access token expires, when the provider says so. */
        public ?int $expiresIn = null,
        /** Anything else the provider returned (page token, etc.). Never logged. */
        public array $extra = [],
    ) {}

    public function expiresAt(): ?CarbonImmutable
    {
        if ($this->expiresIn === null || $this->expiresIn <= 0) {
            return null;
        }

        return now()->addSeconds($this->expiresIn)->toImmutable();
    }
}
