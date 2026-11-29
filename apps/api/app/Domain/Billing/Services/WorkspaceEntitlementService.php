<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\EntitlementAllowance;
use App\Enums\PlanFeature;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;

/**
 * Returns configured allowance, NOT remaining usage.
 * Numeric limits must be checked against a metered usage ledger (future step).
 */
final class WorkspaceEntitlementService
{
    public function allowance(Workspace $workspace, PlanFeature $feature): EntitlementAllowance
    {
        // Do NOT select the newest "active" record; choosing the newest
        // subscription avoids falling back to an earlier canceled plan.
        $subscription = WorkspaceSubscription::query()
            ->where('workspace_id', $workspace->getKey())
            ->latest('id')
            ->first();

        if ($subscription === null || !$this->hasCurrentAccess($subscription)) {
            return EntitlementAllowance::denied();
        }

        $entitlement = $subscription->entitlements()
            ->where('feature_key', $feature->value)
            ->first();

        if ($entitlement === null || !$entitlement->is_enabled) {
            return EntitlementAllowance::denied();
        }

        return new EntitlementAllowance(true, $entitlement->limit_value);
    }

    private function hasCurrentAccess(WorkspaceSubscription $subscription): bool
    {
        if (!$subscription->status->potentiallyGrantsAccess()) {
            return false;
        }

        if (
            $subscription->current_period_ends_at === null ||
            $subscription->current_period_ends_at->isPast()
        ) {
            return false;
        }

        if ($subscription->status === WorkspaceSubscriptionStatus::Trialing) {
            return $subscription->trial_ends_at !== null && $subscription->trial_ends_at->isFuture();
        }

        return true;
    }
}
