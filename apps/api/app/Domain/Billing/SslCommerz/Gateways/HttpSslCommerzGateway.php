<?php

namespace App\Domain\Billing\SslCommerz\Gateways;

use App\Domain\Billing\SslCommerz\Contracts\SslCommerzGateway;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class HttpSslCommerzGateway implements SslCommerzGateway
{
    private function baseUrl(): string
    {
        return config('sslcommerz_billing.sandbox')
            ? 'https://sandbox.sslcommerz.com'
            : 'https://securepay.sslcommerz.com';
    }

    private function credentials(): array
    {
        $id = config('sslcommerz_billing.store_id');
        $password = config('sslcommerz_billing.store_password');

        if (!is_string($id) || $id === '' || !is_string($password) || $password === '') {
            throw new RuntimeException('SSLCOMMERZ credentials are not configured.');
        }

        // Keep live-mode deployment a deliberate later step.
        if (!config('sslcommerz_billing.sandbox')) {
            throw new RuntimeException('This integration is sandbox-only until production approval.');
        }

        return ['store_id' => $id, 'store_passwd' => $password];
    }

    public function createSession(array $payload): array
    {
        try {
            $response = Http::asForm()
                ->connectTimeout(10)->timeout(30)
                ->post($this->baseUrl() . '/gwprocess/v4/api.php', array_merge(
                    $payload, $this->credentials()
                ));
            $response->throw();
            $json = $response->json();
            if (!is_array($json)) {
                throw new RuntimeException('Invalid SSLCOMMERZ session response.');
            }
            return $json;
        } catch (Throwable $e) {
            // Don't leak credentials, transport URLs or the provider response.
            throw new RuntimeException('Unable to initiate SSLCOMMERZ checkout.');
        }
    }

    public function validate(string $validationId): array
    {
        try {
            $response = Http::connectTimeout(10)->timeout(30)
                ->get($this->baseUrl() . '/validator/api/validationserverAPI.php', array_merge(
                    ['val_id' => $validationId, 'v' => 1, 'format' => 'json'],
                    $this->credentials()
                ));
            $response->throw();
            $json = $response->json();
            if (!is_array($json)) {
                throw new RuntimeException('Invalid SSLCOMMERZ validation response.');
            }
            return $json;
        } catch (Throwable $e) {
            throw new RuntimeException('Unable to validate SSLCOMMERZ payment.');
        }
    }
}
