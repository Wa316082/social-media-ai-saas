<?php

namespace App\Domain\Billing\SslCommerz\Contracts;

interface SslCommerzGateway
{
    /** @return array<string, mixed> */
    public function createSession(array $payload): array;

    /** @return array<string, mixed> */
    public function validate(string $validationId): array;
}
