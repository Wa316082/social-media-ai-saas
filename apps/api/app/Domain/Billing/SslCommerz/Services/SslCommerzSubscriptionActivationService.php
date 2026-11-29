<?php

namespace App\Domain\Billing\SslCommerz\Services;

use App\Enums\BillingInterval;
use App\Enums\PlanFeature;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\BillingSslcommerzFulfillment;
use App\Models\BillingSslcommerzPayment;
use App\Models\PlanPrice;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Support\Facades\DB;

/**
 * Internal fulfillment ONLY. Payment verification lives in
 * SslCommerzVerificationService; this service never trusts callback input.
 *
 * Concurrency: lock the workspace first, then the payment; one ledger record
 * per payment_id is enforced by a DB unique constraint. New paid subscriptions
 * are created only after verification of the provider payment is persisted.
 */
final class SslCommerzSubscriptionActivationService
{
    /**
     * @return 'activated'|'already_activated'|'held'|'not_verified'
     */
    public function activateVerified(BillingSslcommerzPayment $payment): string
    {
        return DB::transaction(function () use ($payment): string {
            // Read only the immutable workspace locator before obtaining locks.
            $candidate = BillingSslcommerzPayment::query()->findOrFail($payment->getKey());
            $workspace = Workspace::query()->lockForUpdate()
                ->findOrFail($candidate->workspace_id);
            $locked = BillingSslcommerzPayment::query()->lockForUpdate()
                ->findOrFail($candidate->getKey());

            if ((int) $locked->workspace_id !== (int) $workspace->getKey()) {
                // Never fulfill a payment against a different workspace.
                throw new \LogicException('Payment workspace changed while fulfilling.');
            }

            $existing = BillingSslcommerzFulfillment::query()
                ->where('payment_id', $locked->getKey())
                ->first();
            if ($existing !== null) {
                return $existing->status === 'applied' ? 'already_activated' : 'held';
            }

            // All checks are performed against the saved verification result;
            // neither IPN nor success URL parameters can mark this as verified.
            if (
                $locked->status !== 'verified' ||
                $locked->risk_level !== 0 ||
                $locked->verified_at === null ||
                !is_string($locked->validation_id) || $locked->validation_id === ''
            ) {
                return 'not_verified';
            }

            $workspaceStatus = $workspace->status instanceof \BackedEnum
                ? $workspace->status->value : $workspace->status;
            if ($workspaceStatus !== 'active') {
                return $this->hold($locked, 'workspace_not_active');
            }

            $price = PlanPrice::query()->with('plan')
                ->findOrFail($locked->plan_price_id);
            if (
                $price->plan === null ||
                $price->currency !== 'BDT' ||
                $locked->currency !== 'BDT' ||
                (int) $price->amount_minor !== $locked->amount_minor
            ) {
                return $this->hold($locked, 'price_snapshot_mismatch');
            }

            $interval = $price->billing_interval;
            if (!$interval instanceof BillingInterval) {
                return $this->hold($locked, 'invalid_billing_interval');
            }

            // A plan or price may have been hidden/archived after checkout.
            // An already verified purchase must honor the original agreed price.
            $entitlements = $price->plan->entitlements()->get();
            foreach ([PlanFeature::SocialAccounts, PlanFeature::ScheduledPosts] as $required) {
                $entry = $entitlements->first(
                    fn ($row): bool => $row->feature_key === $required
                );
                if ($entry === null || !$entry->is_enabled) {
                    return $this->hold($locked, 'required_entitlements_missing');
                }
            }

            $latest = WorkspaceSubscription::query()
                ->where('workspace_id', $workspace->getKey())
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            // This module deliberately does NOT implement renewals or upgrades
            // of a current paid term. Hold instead of discarding a real payment.
            if (
                $latest !== null &&
                $latest->status === WorkspaceSubscriptionStatus::Active &&
                $latest->current_period_ends_at !== null &&
                $latest->current_period_ends_at->isFuture()
            ) {
                return $this->hold($locked, 'active_paid_subscription_exists');
            }

            $now = now();
            $endsAt = match ($interval) {
                BillingInterval::Monthly => $now->copy()->addMonthNoOverflow(),
                BillingInterval::Yearly => $now->copy()->addYearNoOverflow(),
            };

            // Immediate trial-to-paid conversion is supported. This does NOT
            // change or delete historical trial entitlements.
            if (
                $latest !== null &&
                $latest->status === WorkspaceSubscriptionStatus::Trialing &&
                $latest->current_period_ends_at?->isFuture()
            ) {
                $latest->forceFill([
                    'status' => WorkspaceSubscriptionStatus::Canceled->value,
                    'canceled_at' => $now,
                    'ended_at' => $now,
                ])->save();
            }

            $subscription = WorkspaceSubscription::query()->create([
                'workspace_id' => $workspace->getKey(),
                'plan_id' => $price->plan->getKey(),
                'plan_price_id' => $price->getKey(),
                'status' => WorkspaceSubscriptionStatus::Active->value,
                'source' => 'provider',
                'provider' => 'sslcommerz',
                // One-off SSLCOMMERZ payments have no recurring provider subscription ID.
                'provider_customer_id' => null,
                'provider_subscription_id' => null,
                'currency' => $locked->currency,
                'amount_minor' => $locked->amount_minor,
                'billing_interval' => $interval->value,
                'started_at' => $now,
                'current_period_starts_at' => $now,
                'current_period_ends_at' => $endsAt,
                'cancel_at_period_end' => false,
            ]);

            foreach ($entitlements as $entry) {
                $subscription->entitlements()->create([
                    'feature_key' => $entry->feature_key->value,
                    'is_enabled' => $entry->is_enabled,
                    'limit_value' => $entry->limit_value,
                ]);
            }

            $this->writeFulfillment(
                $locked, 'applied', null, $subscription->getKey()
            );

            return 'activated';
        }, attempts: 3);
    }

    private function hold(BillingSslcommerzPayment $payment, string $reason): string
    {
        $this->writeFulfillment($payment, 'held', $reason, null);
        return 'held';
    }

    private function writeFulfillment(
        BillingSslcommerzPayment $payment,
        string $status,
        ?string $reason,
        ?int $subscriptionId
    ): void {
        // A unique DB index on payment_id prevents duplicate fulfillment.
        $row = new BillingSslcommerzFulfillment();
        $row->forceFill([
            'payment_id' => $payment->getKey(),
            'workspace_id' => $payment->workspace_id,
            'workspace_subscription_id' => $subscriptionId,
            'status' => $status,
            'reason' => $reason,
        ]);
        $row->save();
    }
}
