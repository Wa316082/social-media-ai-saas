<?php

namespace App\Domain\Billing\SslCommerz\Services;

use App\Domain\Billing\Services\BillingInvoiceService;
use App\Models\BillingRenewalOrder;
use App\Models\BillingSslcommerzPayment;

/** Common fulfillment entry point for callbacks and reconciliation. */
final class SslCommerzPaymentFinalizer
{
    public function __construct(
        private readonly SslCommerzSubscriptionActivationService $firstPurchase,
        private readonly SslCommerzRenewalFulfillmentService $renewal,
        private readonly BillingInvoiceService $invoices,
    ) {}

    /** @return 'activated'|'already_activated'|'held'|'not_verified' */
    public function activateVerified(BillingSslcommerzPayment $payment): string
    {
        $isRenewal = BillingRenewalOrder::query()
            ->where('payment_id', $payment->getKey())->exists();
        $outcome = $isRenewal
            ? $this->renewal->fulfill($payment)
            : $this->firstPurchase->activateVerified($payment);

        // Safe on duplicate callbacks. Also repairs a prior missing receipt.
        if (in_array($outcome, ['activated', 'already_activated'], true)) {
            $this->invoices->issueFromAppliedPayment($payment);
        }
        return $outcome;
    }
}
