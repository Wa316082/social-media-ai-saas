<?php

namespace App\Http\Controllers\Api\V1\Billing\Concerns;

use App\Models\Plan;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Http\Request;

trait CustomerBilling
{
    /**
     * Billing data is owner-only. Active members do not get billing access.
     * Matches WorkspaceBillingHistoryController::ownedWorkspace().
     */
    private function ownedWorkspace(Request $request, string $publicId): Workspace
    {
        $workspace = Workspace::query()->where('public_id', $publicId)->firstOrFail();
        abort_unless((int) $workspace->owner_id === (int) $request->user()->getKey(), 403);
        return $workspace;
    }

    /**
     * A trial is available only when the workspace has never had a
     * subscription and a trial-eligible plan (active, public, trial_days >= 1,
     * with an active price) exists. Never trust the client for this.
     */
    private function trialAvailable(Workspace $workspace): bool
    {
        if (WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->exists()) {
            return false;
        }

        return Plan::query()->publiclyAvailable()
            ->where('trial_days', '>=', 1)
            ->whereHas('prices', fn ($query) => $query->where('status', 'active'))
            ->exists();
    }

    /**
     * Subscription shape shared by the subscription and trial endpoints.
     * Plan name and price come from the subscription's own relations and
     * stored (snapshot) fields, so a plan that was later hidden or archived
     * still shows its name and agreed price.
     */
    private function subscriptionData(WorkspaceSubscription $subscription, bool $trialAvailable): array
    {
        return [
            'reference' => $subscription->public_id,
            'status' => $subscription->status->value,
            'source' => $subscription->source,
            'plan' => $subscription->plan ? [
                'id' => $subscription->plan->public_id,
                'code' => $subscription->plan->code,
                'name' => $subscription->plan->name,
            ] : null,
            'price' => [
                'id' => $subscription->plan_price_id,
                'currency' => $subscription->currency,
                'amount_minor' => $subscription->amount_minor,
                'billing_interval' => $subscription->billing_interval->value,
            ],
            'started_at' => $subscription->started_at?->toIso8601String(),
            'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
            'current_period_starts_at' => $subscription->current_period_starts_at?->toIso8601String(),
            'current_period_ends_at' => $subscription->current_period_ends_at?->toIso8601String(),
            'cancel_at_period_end' => $subscription->cancel_at_period_end,
            'canceled_at' => $subscription->canceled_at?->toIso8601String(),
            'ended_at' => $subscription->ended_at?->toIso8601String(),
            'entitlements' => $subscription->entitlements->map(fn ($row): array => [
                'feature_key' => $row->feature_key->value,
                'is_enabled' => $row->is_enabled,
                'limit_value' => $row->limit_value,
            ])->values()->all(),
            'trial_available' => $trialAvailable,
        ];
    }
}
