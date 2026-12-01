<?php

namespace App\Domain\Social\Data;

/** Provider profile normalised to the shape SocialAccount stores. */
final readonly class SocialProfile
{
    public function __construct(
        /** The provider's own id for this account (page id, user id, channel id…). */
        public string $providerAccountId,
        public ?string $name = null,
        public ?string $username = null,
        public ?string $avatarUrl = null,
        /** Provider-specific extras (page category, email…). Never contains tokens. */
        public array $metadata = [],
    ) {}
}
