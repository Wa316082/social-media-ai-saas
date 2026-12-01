<?php

namespace App\Domain\Billing\SslCommerz\Services;

use App\Domain\Billing\SslCommerz\Contracts\SslCommerzGateway;
use App\Enums\PlanPriceStatus;
use App\Enums\PlanStatus;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\BillingSslcommerzPayment;
use App\Models\PlanPrice;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use App\Support\TestPayments;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class SslCommerzCheckoutService
{
    public function __construct(private readonly SslCommerzGateway $gateway) {}

    /**
     * Called only after HTTP authentication. Enforces owner-only billing access
     * again here, rather than trusting controller or client-provided amounts.
     *
     * @param array<string, string> $contact
     */
    public function begin(Workspace $workspace, User $actor, PlanPrice $price, array $contact): BillingSslcommerzPayment
    {
        if (!config('sslcommerz_billing.sandbox')) {
            throw ValidationException::withMessages(['gateway' => ['Checkout is sandbox-only for now.']]);
        }

        if ((int) $workspace->owner_id !== (int) $actor->getKey()) {
            throw ValidationException::withMessages(['workspace' => ['Only the workspace owner may start checkout.']]);
        }

        $workspaceStatus = $workspace->status instanceof \BackedEnum ? $workspace->status->value : $workspace->status;
        if ($workspaceStatus !== 'active') {
            throw ValidationException::withMessages(['workspace' => ['Workspace is not active.']]);
        }

        $latestSubscription = WorkspaceSubscription::query()
            ->where('workspace_id', $workspace->getKey())
            ->orderByDesc('id')
            ->first();

        if (
            $latestSubscription !== null &&
            $latestSubscription->status === WorkspaceSubscriptionStatus::Active &&
            $latestSubscription->current_period_ends_at?->isFuture()
        ) {
            throw ValidationException::withMessages([
                'subscription' => [
                    'This workspace already has an active paid subscription. ' .
                    'Renewals and upgrades require the billing change workflow.',
                ],
            ]);
        }

        $price = PlanPrice::query()->with('plan')->findOrFail($price->getKey());
        $plan = $price->plan;

        if (!$plan || $plan->status !== PlanStatus::Active || !$plan->is_public
            || $price->status !== PlanPriceStatus::Active) {
            throw ValidationException::withMessages(['price' => ['Price is not currently available for purchase.']]);
        }

        // BDT-only in first integration. Other currencies require gateway
        // FX settlement and currency_amount verification before being enabled.
        if ($price->currency !== 'BDT'
            || $price->amount_minor < (int) config('sslcommerz_billing.min_amount_minor')
            || $price->amount_minor > (int) config('sslcommerz_billing.max_amount_minor')) {
            throw ValidationException::withMessages(['price' => ['Select a BDT price between 10 and 500,000 BDT.']]);
        }

        $callbackBase = rtrim((string) config('sslcommerz_billing.callback_base_url'), '/');
        if (!filter_var($callbackBase, FILTER_VALIDATE_URL)
            || !in_array(parse_url($callbackBase, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw ValidationException::withMessages(['gateway' => ['Configure a valid callback base URL.']]);
        }

        $payment = BillingSslcommerzPayment::query()->create([
            'tran_id' => 'SC' . (string) Str::ulid(), // 28 characters; max 30
            'workspace_id' => $workspace->getKey(),
            'plan_price_id' => $price->getKey(),
            'initiated_by' => $actor->getKey(),
            'status' => 'pending',
            'is_test' => TestPayments::enabled(),
            'amount_minor' => $price->amount_minor,
            'currency' => 'BDT',
        ]);

        if (TestPayments::enabled()) {
            // Dev-only test mode (Module 8): there is no gateway session
            // without SSLCOMMERZ credentials, so skip createSession
            // entirely. The payment is ready for the test-pay endpoint,
            // which runs the real fulfillment chain. All validation above
            // (owner, workspace, plan, price, amount) still applies.
            $payment->forceFill([
                'status' => 'redirect_ready',
                'gateway_url' => null,
                'provider_session_key' => null,
            ])->save();

            return $payment->refresh();
        }

        $payload = [
            'total_amount' => self::minorToDecimal($payment->amount_minor),
            'currency' => 'BDT',
            'tran_id' => $payment->tran_id,
            'success_url' => $callbackBase . '/api/v1/billing/sslcommerz/success',
            'fail_url' => $callbackBase . '/api/v1/billing/sslcommerz/fail',
            'cancel_url' => $callbackBase . '/api/v1/billing/sslcommerz/cancel',
            'ipn_url' => $callbackBase . '/api/v1/billing/sslcommerz/ipn',
            'emi_option' => 0,
            'product_name' => 'Socirova ' . $plan->name . ' Subscription',
            'product_category' => 'Software subscription',
            'product_profile' => 'non-physical-goods',
            'shipping_method' => 'NO',
            'cus_name' => $contact['name'],
            'cus_email' => $contact['email'],
            'cus_add1' => $contact['address'],
            'cus_city' => $contact['city'],
            'cus_postcode' => $contact['postcode'],
            'cus_country' => $contact['country'],
            'cus_phone' => $contact['phone'],
            'value_a' => (string) $workspace->getKey(),
            'value_b' => (string) $price->getKey(),
        ];

        try {
            $response = $this->gateway->createSession($payload);
            $url = (string) ($response['GatewayPageURL'] ?? '');
            $sessionKey = (string) ($response['sessionkey'] ?? '');
            $allowedHost = 'sandbox.sslcommerz.com';
            if (
                strtoupper((string) ($response['status'] ?? '')) !== 'SUCCESS'
                || $url === ''
                || parse_url($url, PHP_URL_SCHEME) !== 'https'
                || parse_url($url, PHP_URL_HOST) !== $allowedHost
            ) {
                throw new RuntimeException('Gateway did not provide a valid hosted checkout URL.');
            }

            $payment->forceFill([
                'status' => 'redirect_ready',
                'gateway_url' => $url,
                'provider_session_key' => $sessionKey !== '' ? $sessionKey : null,
            ])->save();
        } catch (\Throwable $e) {
            $payment->forceFill(['status' => 'session_failed'])->save();
            throw new RuntimeException('Unable to create a payment session. Please retry later.');
        }

        return $payment->refresh();
    }

    public static function minorToDecimal(int $amountMinor): string
    {
        return intdiv($amountMinor, 100) . '.' . str_pad((string) ($amountMinor % 100), 2, '0', STR_PAD_LEFT);
    }
}
