<?php

namespace App\Domain\Billing\SslCommerz\Services;

use App\Domain\Billing\SslCommerz\Contracts\SslCommerzGateway;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\BillingRenewalOrder;
use App\Models\BillingSslcommerzPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use App\Support\TestPayments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Manual hosted renewal. Selects amount + historic price strictly server-side.
 * Never grants paid access. Payment authorization remains with IPN validation.
 */
final class SslCommerzRenewalCheckoutService
{
    public function __construct(private readonly SslCommerzGateway $gateway) {}

    /** @param array<string, string> $contact */
    public function begin(Workspace $workspace, User $actor, array $contact): BillingSslcommerzPayment
    {
        if (!config('sslcommerz_billing.sandbox')) {
            throw ValidationException::withMessages(['gateway' => ['Renewal checkout is sandbox-only until live billing is audited.']]);
        }
        if ((int) $workspace->owner_id !== (int) $actor->getKey()) {
            throw ValidationException::withMessages(['workspace' => ['Only the workspace owner can renew billing.']]);
        }

        $callbackBase = rtrim((string) config('sslcommerz_billing.callback_base_url'), '/');
        if (!filter_var($callbackBase, FILTER_VALIDATE_URL)
            || parse_url($callbackBase, PHP_URL_SCHEME) !== 'https') {
            throw ValidationException::withMessages(['gateway' => ['Set a public HTTPS SSLCOMMERZ callback URL.']]);
        }

        [$payment, $subscription] = DB::transaction(function () use ($workspace, $actor): array {
            $lockedWorkspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->getKey());
            $status = $lockedWorkspace->status instanceof \BackedEnum
                ? $lockedWorkspace->status->value : $lockedWorkspace->status;
            if ($status !== 'active') {
                throw ValidationException::withMessages(['workspace' => ['Workspace is not active.']]);
            }
            $sub = WorkspaceSubscription::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->orderByDesc('id')->lockForUpdate()->first();
            if (!$sub || $sub->provider !== 'sslcommerz' || $sub->source !== 'provider'
                || !in_array($sub->status, [WorkspaceSubscriptionStatus::Active, WorkspaceSubscriptionStatus::Expired], true)
                || !$sub->current_period_ends_at || $sub->cancel_at_period_end) {
                throw ValidationException::withMessages(['subscription' => ['No eligible paid subscription found for renewal.']]);
            }
            $now = now();
            if ($sub->current_period_ends_at->greaterThan($now->copy()->addDays((int) config('saas_renewals.open_days_before_expiry', 14)))
                || $sub->current_period_ends_at->lessThan($now->copy()->subDays((int) config('saas_renewals.reactivation_grace_days', 30)))) {
                throw ValidationException::withMessages(['subscription' => ['Renewal is outside the configured renewal window.']]);
            }
            $minor = (int) $sub->amount_minor;
            if ($sub->currency !== 'BDT' || $minor < (int) config('sslcommerz_billing.min_amount_minor')
                || $minor > (int) config('sslcommerz_billing.max_amount_minor')) {
                throw ValidationException::withMessages(['subscription' => ['Only eligible BDT payments can be renewed.']]);
            }

            // Only one unfinished session for a subscription may be presented at a time.
            $outstanding = BillingRenewalOrder::query()->with('payment')
                ->where('subscription_id', $sub->getKey())->where('status', 'pending')
                ->orderByDesc('id')->lockForUpdate()->get();
            foreach ($outstanding as $order) {
                if ($order->checkout_expires_at->isFuture()) {
                    // A real payment is reusable only with its gateway URL;
                    // a test payment (Module 8) has none, but is equally
                    // reusable — return it instead of erroring on retry.
                    if ($order->payment?->status === 'redirect_ready'
                        && ($order->payment->gateway_url || $order->payment->is_test)) {
                        return [$order->payment, $sub];
                    }
                    throw ValidationException::withMessages(['renewal' => ['A renewal session is being prepared; retry shortly.']]);
                }
                // Do not overwrite verified payments: a late IPN may still arrive.
                if (!in_array($order->payment?->status, ['verified', 'risky'], true)) {
                    $order->forceFill(['status' => 'failed'])->save();
                }
            }

            $payment = BillingSslcommerzPayment::query()->create([
                'tran_id' => 'SC' . (string) Str::ulid(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'plan_price_id' => $sub->plan_price_id,
                'initiated_by' => $actor->getKey(),
                'status' => 'pending',
                'is_test' => TestPayments::enabled(),
                'amount_minor' => $minor,
                'currency' => 'BDT',
            ]);
            $order = new BillingRenewalOrder();
            $order->forceFill([
                'payment_id' => $payment->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'subscription_id' => $sub->getKey(),
                'status' => 'pending',
                'expected_period_ends_at' => $sub->current_period_ends_at,
                'checkout_expires_at' => $now->copy()->addMinutes((int) config('saas_renewals.checkout_expiry_minutes', 30)),
            ])->save();
            return [$payment, $sub];
        }, attempts: 3);

        if ($payment->status === 'redirect_ready' && $payment->gateway_url) {
            return $payment;
        }

        if (TestPayments::enabled()) {
            // Dev-only test mode (Module 8): skip the gateway session
            // entirely — there are no SSLCOMMERZ credentials while the
            // project is being built. A payment created above is marked
            // redirect_ready; one returned from the outstanding-order loop
            // already is. The test-pay endpoint runs the real fulfillment.
            if ($payment->status === 'pending') {
                $payment->forceFill([
                    'status' => 'redirect_ready',
                    'gateway_url' => null,
                    'provider_session_key' => null,
                ])->save();
            }

            return $payment->refresh();
        }

        $payload = [
            'total_amount' => SslCommerzCheckoutService::minorToDecimal($payment->amount_minor),
            'currency' => 'BDT', 'tran_id' => $payment->tran_id,
            'success_url' => $callbackBase . '/api/v1/billing/sslcommerz/success',
            'fail_url' => $callbackBase . '/api/v1/billing/sslcommerz/fail',
            'cancel_url' => $callbackBase . '/api/v1/billing/sslcommerz/cancel',
            'ipn_url' => $callbackBase . '/api/v1/billing/sslcommerz/ipn',
            'emi_option' => 0, 'product_name' => 'Socirova Renewal - ' . $subscription->plan->name,
            'product_category' => 'Software subscription', 'product_profile' => 'non-physical-goods',
            'shipping_method' => 'NO',
            'cus_name' => $contact['name'], 'cus_email' => $contact['email'],
            'cus_add1' => $contact['address'], 'cus_city' => $contact['city'],
            'cus_postcode' => $contact['postcode'], 'cus_country' => $contact['country'],
            'cus_phone' => $contact['phone'],
            'value_a' => (string) $workspace->getKey(),
            'value_b' => (string) $subscription->getKey(),
        ];

        try {
            $result = $this->gateway->createSession($payload);
            $url = (string) ($result['GatewayPageURL'] ?? '');
            if (strtoupper((string) ($result['status'] ?? '')) !== 'SUCCESS'
                || parse_url($url, PHP_URL_SCHEME) !== 'https'
                || parse_url($url, PHP_URL_HOST) !== 'sandbox.sslcommerz.com') {
                throw new RuntimeException('Gateway session response rejected.');
            }
            $payment->forceFill([
                'status' => 'redirect_ready',
                'gateway_url' => $url,
                'provider_session_key' => $result['sessionkey'] ?? null,
            ])->save();
        } catch (Throwable $e) {
            $payment->forceFill(['status' => 'session_failed'])->save();
            BillingRenewalOrder::query()->where('payment_id', $payment->getKey())
                ->update(['status' => 'failed']);
            report($e);
            throw new RuntimeException('Unable to start the renewal session. Try again later.');
        }

        return $payment->refresh();
    }
}
