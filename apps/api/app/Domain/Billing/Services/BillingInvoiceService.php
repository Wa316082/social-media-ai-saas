<?php

namespace App\Domain\Billing\Services;

use App\Models\BillingInvoice;
use App\Models\BillingRenewalOrder;
use App\Models\BillingSslcommerzFulfillment;
use App\Models\BillingSslcommerzPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Creates immutable payment receipts, not statutory VAT/tax invoices. */
final class BillingInvoiceService
{
    public function issueFromAppliedPayment(BillingSslcommerzPayment $payment): ?BillingInvoice
    {
        return DB::transaction(function () use ($payment): ?BillingInvoice {
            $locked = BillingSslcommerzPayment::query()
                ->lockForUpdate()->findOrFail($payment->getKey());
            $existing = BillingInvoice::query()->where('payment_id', $locked->getKey())->first();
            if ($existing) {
                return $existing;
            }
            $fulfillment = BillingSslcommerzFulfillment::query()
                ->where('payment_id', $locked->getKey())->first();
            if (!$fulfillment || $fulfillment->status !== 'applied') {
                return null;
            }
            if ($locked->status !== 'verified' || $locked->risk_level !== 0 || !$locked->verified_at) {
                throw new LogicException('Cannot issue a paid receipt from an unverified payment.');
            }
            $subscription = WorkspaceSubscription::query()
                ->findOrFail($fulfillment->workspace_subscription_id);
            $workspace = Workspace::query()->findOrFail($fulfillment->workspace_id);
            if ((int) $subscription->workspace_id !== (int) $locked->workspace_id
                || (int) $workspace->getKey() !== (int) $locked->workspace_id) {
                throw new LogicException('Payment, receipt and subscription workspace mismatch.');
            }
            $renewal = BillingRenewalOrder::query()->where('payment_id', $locked->getKey())->first();
            if ($renewal) {
                if ($renewal->status !== 'paid' || !$renewal->period_starts_at || !$renewal->period_ends_at) {
                    throw new LogicException('Renewal period is not finalized.');
                }
                $startsAt = $renewal->period_starts_at;
                $endsAt = $renewal->period_ends_at;
            } else {
                // The first paid purchase uses original start and current period end.
                $startsAt = $subscription->started_at;
                $endsAt = match ($subscription->billing_interval) {
                    \App\Enums\BillingInterval::Monthly => $startsAt?->copy()->addMonthNoOverflow(),
                    \App\Enums\BillingInterval::Yearly => $startsAt?->copy()->addYearNoOverflow(),
                }; // Immutable initial term even if the subscription has since renewed
            }
            if (!$startsAt || !$endsAt) {
                throw new LogicException('Missing subscription coverage dates.');
            }
            $actor = User::query()->findOrFail($locked->initiated_by);
            $invoice = new BillingInvoice();
            $invoice->forceFill([
                'invoice_number' => 'SOC-R-' . str_pad((string) $locked->getKey(), 10, '0', STR_PAD_LEFT),
                'payment_id' => $locked->getKey(),
                'workspace_id' => $workspace->getKey(),
                'subscription_id' => $subscription->getKey(),
                'document_type' => 'payment_receipt',
                'currency' => $locked->currency,
                'amount_minor' => $locked->amount_minor,
                'merchant_name' => (string) config('saas_renewals.merchant_name', config('app.name')),
                'workspace_name' => $workspace->name,
                'plan_name' => $subscription->plan->name,
                'buyer_email' => $actor->email,
                'period_starts_at' => $startsAt,
                'period_ends_at' => $endsAt,
                'paid_at' => $locked->verified_at,
            ])->save();
            return $invoice;
        }, attempts: 3);
    }
}
