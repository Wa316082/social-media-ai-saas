<?php

namespace App\Domain\Billing\Data;

final readonly class EntitlementAllowance
{
    public function __construct(
        public bool $enabled,
        public ?int $limit,
    ) {}

    public static function denied(): self
    {
        return new self(false, null);
    }
}
