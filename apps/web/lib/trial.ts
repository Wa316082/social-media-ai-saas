import {
  apiGet,
  apiPost,
  type PlansResponse,
  type SubscriptionResponse,
} from "./api";

/**
 * Start a free trial for a workspace (Module 11 Phase 1) — the same
 * flow the dashboard uses: find the first purchasable price on a plan
 * with a trial, then POST it to the trial endpoint. Returns the
 * subscription response so the caller can refresh its own state.
 * Throws when no trial-eligible plan price exists.
 */
export async function startTrialForWorkspace(
  workspaceId: string,
): Promise<SubscriptionResponse> {
  const { plans } = await apiGet<PlansResponse>("/billing/plans");
  const trialPrice = plans
    .filter((plan) => plan.trial_days >= 1)
    .flatMap((plan) => plan.prices)
    .find((price) => price.purchasable);
  if (!trialPrice) {
    throw new Error("No trial-eligible plan price is available.");
  }
  return apiPost<SubscriptionResponse>(
    `/workspaces/${workspaceId}/billing/trial`,
    { plan_price_id: trialPrice.id },
  );
}
