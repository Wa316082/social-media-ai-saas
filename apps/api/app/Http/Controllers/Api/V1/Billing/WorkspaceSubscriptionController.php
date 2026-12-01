<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Http\Controllers\Api\V1\Billing\Concerns\CustomerBilling;
use App\Http\Controllers\Controller;
use App\Models\WorkspaceSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspaceSubscriptionController extends Controller
{
    use CustomerBilling;

    /**
     * Latest subscription for the workspace. Returns data:null (200, not
     * 404) when the workspace has never had a subscription, so the
     * frontend can show "no plan yet" together with trial availability.
     */
    public function show(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $latest = WorkspaceSubscription::query()
            ->with(['plan', 'planPrice', 'entitlements'])
            ->where('workspace_id', $workspace->getKey())
            ->latest('id')
            ->first();

        $trialAvailable = $this->trialAvailable($workspace);

        return response()->json([
            'data' => $latest ? $this->subscriptionData($latest, $trialAvailable) : null,
            'trial_available' => $trialAvailable,
        ]);
    }
}
