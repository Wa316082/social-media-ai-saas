<?php

namespace App\Domain\Billing\SslCommerz\Services;

use App\Domain\Billing\SslCommerz\Contracts\SslCommerzGateway;
use App\Models\BillingSslcommerzPayment;
use Illuminate\Support\Facades\DB;

/**
 * Records validated provider payment evidence, but NEVER activates subscriptions.
 * The later paid-provisioning module must separately consume verified, non-risky
 * attempts once and snapshot entitlements with an audited transaction.
 */
final class SslCommerzVerificationService
{
    public function __construct(private readonly SslCommerzGateway $gateway) {}

    public function process(array $notification, string $source): string
    {
        if (!in_array($source, ['ipn', 'success'], true)) {
            return 'ignored';
        }

        $tranId = $notification['tran_id'] ?? null;
        $valId = $notification['val_id'] ?? null;

        if (!is_string($tranId) || strlen($tranId) > 30 ||
            !is_string($valId) || $valId === '' || strlen($valId) > 80) {
            return 'ignored';
        }

        $payment = BillingSslcommerzPayment::query()->where('tran_id', $tranId)->first();
        if ($payment === null) {
            return 'ignored';
        }

        if ($payment->status === 'verified' && $payment->validation_id === $valId) {
            $this->record($payment->id, $source, $notification, 'duplicate');
            return 'duplicate';
        }

        // Always validate with SSLCOMMERZ server; never trust IPN/browser POST.
        $validated = $this->gateway->validate($valId);

        $result = 'rejected';
        if ($this->validates($validated, $payment, $valId)) {
            $result = ((string) ($validated['risk_level'] ?? '') === '0') ? 'verified' : 'risky';
        }

        return DB::transaction(function () use (
            $payment, $valId, $validated, $notification, $source, $result
        ): string {
            $locked = BillingSslcommerzPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->status === 'verified') {
                $result = ($locked->validation_id === $valId) ? 'duplicate' : 'rejected';
            } elseif ($locked->status === 'risky' && $locked->validation_id === $valId) {
                $result = 'duplicate';
            } elseif (in_array($locked->status, ['pending', 'redirect_ready', 'session_failed'], true)
                && in_array($result, ['verified', 'risky'], true)) {
                // Late but valid callbacks can arrive after an initiation timeout.
                $locked->forceFill([
                    'status' => $result,
                    'validation_id' => $valId,
                    'bank_transaction_id' => (string) ($validated['bank_tran_id'] ?? ''),
                    'risk_level' => $result === 'verified' ? 0 : 1,
                    'verified_at' => $result === 'verified' ? now() : null,
                ])->save();
            } else {
                $result = 'rejected';
            }

            $this->record($locked->id, $source, $notification, $result);
            return $result;
        }, attempts: 3);
    }

    private function validates(array $response, BillingSslcommerzPayment $payment, string $valId): bool
    {
        if (!in_array($response['status'] ?? null, ['VALID', 'VALIDATED'], true)) {
            return false;
        }

        if (($response['tran_id'] ?? null) !== $payment->tran_id
            || ($response['val_id'] ?? null) !== $valId) {
            return false;
        }

        if (isset($response['store_id']) &&
            $response['store_id'] !== config('sslcommerz_billing.store_id')) {
            return false;
        }

        if (($response['currency_type'] ?? 'BDT') !== 'BDT'
            || ($response['currency'] ?? 'BDT') !== 'BDT') {
            return false;
        }

        $amount = $response['amount'] ?? null;
        if (!is_string($amount) && !is_numeric($amount)) {
            return false;
        }

        // Avoid float comparisons for money.
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', (string) $amount)) {
            return false;
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');
        $minor = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');

        return $minor === $payment->amount_minor
            && in_array((string) ($response['risk_level'] ?? ''), ['0', '1'], true);
    }

    private function record(int $paymentId, string $source, array $payload, string $result): void
    {
        // Record a minimal fingerprint instead of storing provider card fields.
        DB::table('billing_sslcommerz_callbacks')->insert([
            'payment_id' => $paymentId,
            'source' => $source,
            'payload_sha256' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
            'result' => $result,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
