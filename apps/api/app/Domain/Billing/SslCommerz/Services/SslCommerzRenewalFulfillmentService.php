<?php

namespace App\Domain\Billing\SslCommerz\Services;

use App\Enums\BillingInterval;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\BillingRenewalOrder;
use App\Models\BillingSslcommerzFulfillment;
use App\Models\BillingSslcommerzPayment;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Support\Facades\DB;

/** Only validated, low-risk, recorded SSLCOMMERZ payments may extend a term. */
final class SslCommerzRenewalFulfillmentService
{
    /** @return 'activated'|'already_activated'|'held'|'not_verified' */
    public function fulfill(BillingSslcommerzPayment $payment): string
    {
        return DB::transaction(function () use ($payment): string {
            $candidate = BillingSslcommerzPayment::query()->findOrFail($payment->getKey());
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($candidate->workspace_id);
            $locked = BillingSslcommerzPayment::query()->lockForUpdate()->findOrFail($candidate->getKey());
            $order = BillingRenewalOrder::query()->where('payment_id', $locked->getKey())
                ->lockForUpdate()->firstOrFail();
            $fulfillment = BillingSslcommerzFulfillment::query()
                ->where('payment_id', $locked->getKey())->first();
            if ($fulfillment) {
                return $fulfillment->status === 'applied' ? 'already_activated' : 'held';
            }
            if ($locked->status !== 'verified' || $locked->risk_level !== 0
                || !$locked->verified_at || !$locked->validation_id) {
                return 'not_verified';
            }
            $status = $workspace->status instanceof \BackedEnum
                ? $workspace->status->value : $workspace->status;
            if ($status !== 'active' || (int) $order->workspace_id !== (int) $workspace->getKey()) {
                return $this->hold($order, $locked, 'workspace_inactive_or_mismatch');
            }
            if ($order->status !== 'pending') {
                return $this->hold($order, $locked, 'renewal_order_not_pending');
            }
            // Avoid applying very late payments whose original checkout expired.
            if ($locked->verified_at->greaterThan($order->checkout_expires_at->copy()->addMinutes(30))) {
                return $this->hold($order, $locked, 'late_payment_review');
            }

            $subscription = WorkspaceSubscription::query()
                ->whereKey($order->subscription_id)->lockForUpdate()->first();
            $latestId = WorkspaceSubscription::query()
                ->where('workspace_id', $workspace->getKey())->orderByDesc('id')->value('id');
            if (!$subscription || (int) $latestId !== (int) $subscription->getKey()
                || (int) $subscription->workspace_id !== (int) $workspace->getKey()
                || !in_array($subscription->status, [WorkspaceSubscriptionStatus::Active, WorkspaceSubscriptionStatus::Expired], true)
                || $subscription->source !== 'provider' || $subscription->provider !== 'sslcommerz'
                || $subscription->cancel_at_period_end || !$subscription->current_period_ends_at) {
                return $this->hold($order, $locked, 'subscription_changed');
            }
            // Exact renewal anchor: two pending payments for one term cannot both extend it.
            if (!$subscription->current_period_ends_at->equalTo($order->expected_period_ends_at)) {
                return $this->hold($order, $locked, 'period_already_changed');
            }
            if ((int) $locked->plan_price_id !== (int) $subscription->plan_price_id
                || $locked->currency !== 'BDT' || $subscription->currency !== 'BDT'
                || (int) $locked->amount_minor !== (int) $subscription->amount_minor) {
                return $this->hold($order, $locked, 'renewal_amount_mismatch');
            }
            $interval = $subscription->billing_interval;
            if (!$interval instanceof BillingInterval) {
                return $this->hold($order, $locked, 'invalid_interval');
            }

            $now = now();
            if ($subscription->current_period_ends_at->lessThan(
                $now->copy()->subDays((int) config('saas_renewals.reactivation_grace_days', 30))
            )) {
                return $this->hold($order, $locked, 'renewal_grace_elapsed');
            }
            $starts = $subscription->current_period_ends_at->isFuture()
                ? $subscription->current_period_ends_at->copy() : $now->copy();
            $ends = match ($interval) {
                BillingInterval::Monthly => $starts->copy()->addMonthNoOverflow(),
                BillingInterval::Yearly => $starts->copy()->addYearNoOverflow(),
            };

            $subscription->forceFill([
                'status' => WorkspaceSubscriptionStatus::Active->value,
                'current_period_starts_at' => $starts,
                'current_period_ends_at' => $ends,
                'ended_at' => null,
                'cancel_at_period_end' => false,
            ])->save();
            $order->forceFill([
                'status' => 'paid',
                'period_starts_at' => $starts,
                'period_ends_at' => $ends,
            ])->save();
            $this->writeFulfillment($locked, 'applied', null, $subscription->getKey());
            return 'activated';
        }, attempts: 3);
    }

    private function hold(BillingRenewalOrder $order, BillingSslcommerzPayment $payment, string $reason): string
    {
        $order->forceFill(['status' => 'held'])->save();
        $this->writeFulfillment($payment, 'held', $reason, null);
        return 'held';
    }

    private function writeFulfillment(
        BillingSslcommerzPayment $payment,
        string $status,
        ?string $reason,
        ?int $subscriptionId
    ): void {
        $row = new BillingSslcommerzFulfillment();
        $row->forceFill([
            'payment_id' => $payment->getKey(),
            'workspace_id' => $payment->workspace_id,
            'workspace_subscription_id' => $subscriptionId,
            'status' => $status,
            'reason' => $reason,
        ])->save();
    }
}
