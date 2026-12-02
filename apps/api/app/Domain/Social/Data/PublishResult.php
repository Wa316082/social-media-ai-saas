<?php

namespace App\Domain\Social\Data;

/** What a successful publish returns. Never contains a token. */
final readonly class PublishResult
{
    public function __construct(
        public string $providerPostId,
        public ?string $providerPostUrl = null,
        public bool $isTest = false,
    ) {}
}
