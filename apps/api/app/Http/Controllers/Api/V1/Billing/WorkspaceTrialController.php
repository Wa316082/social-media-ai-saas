<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\Services\WorkspaceSubscriptionService;
use App\Http\Controllers\Api\V1\Billing\Concerns\CustomerBilling;
use App\Http\Controllers\Controller;
use App\Models\PlanPrice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspaceTrialController extends Controller
{
    use CustomerBilling;

    /**
     * Thin wrapper over WorkspaceSubscriptionService::startTrial().
     * The price implies the plan, matching checkout. The service enforces
     * active workspace, single trial per workspace, active + public plan
     * with trial_days >= 1, and an active price belonging to that plan.
     * Its row locks are the duplicate guard — no idempotency key.
     */
    public function store(
        Request $request,
        string $workspacePublicId,
        WorkspaceSubscriptionService $service
    ): JsonResponse {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $data = $request->validate([
            'plan_price_id' => ['required', 'integer', 'min:1', 'exists:plan_prices,id'],
        ]);

        $price = PlanPrice::query()->with('plan')->findOrFail((int) $data['plan_price_id']);
        $plan = $price->plan;
        abort_unless($plan !== null, 422, 'The selected price has no plan.');

        $subscription = $service->startTrial($workspace, $plan, $price)
            ->load(['plan', 'planPrice', 'entitlements']);

        return response()->json([
            'data' => $this->subscriptionData($subscription, false),
            'trial_available' => false,
        ], 201);
    }
}
