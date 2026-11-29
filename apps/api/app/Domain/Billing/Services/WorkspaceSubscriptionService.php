<?php

namespace App\Domain\Billing\Services;

use App\Enums\PlanStatus;
use App\Enums\PlanPriceStatus;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Trial provisioning only. This service deliberately cannot activate paid
 * subscriptions; a verified provider webhook service will own that action.
 * Call ONLY after an authorized user and workspace eligibility have been checked.
 */
final class WorkspaceSubscriptionService
{
    public function startTrial(
        Workspace $workspace,
        Plan $plan,
        PlanPrice $price,
    ): WorkspaceSubscription {
        return DB::transaction(function () use ($workspace, $plan, $price): WorkspaceSubscription {
            // Parent lock serializes competing provisioning calls for this workspace.
            $lockedWorkspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->getKey());

            // Suspended/archived workspaces must not receive trial access.
            $workspaceStatus = $lockedWorkspace->status instanceof \BackedEnum
                ? $lockedWorkspace->status->value
                : $lockedWorkspace->status;

            if ($workspaceStatus !== 'active') {
                throw ValidationException::withMessages([
                    'workspace' => ['Only active workspaces can start a trial.'],
                ]);
            }

            // A single trial per workspace; never allow a new trial after cancellation/expiry.
            if (WorkspaceSubscription::query()->where('workspace_id', $lockedWorkspace->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'workspace' => ['This workspace already has subscription history.'],
                ]);
            }

            $lockedPlan = Plan::query()->lockForUpdate()->findOrFail($plan->getKey());

            if (
                $lockedPlan->status !== PlanStatus::Active ||
                !$lockedPlan->is_public ||
                $lockedPlan->trial_days < 1
            ) {
                throw ValidationException::withMessages([
                    'plan' => ['A published plan with a configured trial is required.'],
                ]);
            }

            $lockedPrice = $lockedPlan->prices()
                ->whereKey($price->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPrice->status !== PlanPriceStatus::Active) {
                throw ValidationException::withMessages([
                    'price' => ['The selected selling price must be active.'],
                ]);
            }

            $now = now();
            $trialEnd = $now->copy()->addDays($lockedPlan->trial_days);

            $subscription = WorkspaceSubscription::query()->create([
                'workspace_id' => $lockedWorkspace->getKey(),
                'plan_id' => $lockedPlan->getKey(),
                'plan_price_id' => $lockedPrice->getKey(),
                'status' => WorkspaceSubscriptionStatus::Trialing->value,
                'source' => 'trial',
                'currency' => $lockedPrice->currency,
                'amount_minor' => $lockedPrice->amount_minor,
                'billing_interval' => $lockedPrice->billing_interval->value,
                'started_at' => $now,
                'trial_ends_at' => $trialEnd,
                'current_period_starts_at' => $now,
                'current_period_ends_at' => $trialEnd,
                'cancel_at_period_end' => false,
            ]);

            // Snapshot the agreed allowances. A future plan change must not
            // silently rewrite this subscription's historical entitlements.
            foreach ($lockedPlan->entitlements()->get() as $entitlement) {
                $subscription->entitlements()->create([
                    'feature_key' => $entitlement->feature_key->value,
                    'is_enabled' => $entitlement->is_enabled,
                    'limit_value' => $entitlement->limit_value,
                ]);
            }

            return $subscription->load(['plan', 'planPrice', 'entitlements']);
        }, attempts: 3);
    }
}
