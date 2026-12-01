"use client";

import { useCallback, useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import Link from "next/link";
import {
  ApiError,
  apiGet,
  formatMoney,
  type Plan,
  type PlansResponse,
} from "@/lib/api";
import { clearToken, useRequireLogin } from "@/lib/auth";
import { useWorkspaces, WorkspacePicker } from "@/lib/useWorkspaces";

export default function PlansPage() {
  const token = useRequireLogin();
  const router = useRouter();
  const { workspaces, selectedId, setSelectedId, loading: wsLoading } =
    useWorkspaces(token);
  const [plans, setPlans] = useState<Plan[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    setError(null);
    try {
      const res = await apiGet<PlansResponse>("/billing/plans");
      setPlans(res.plans);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        clearToken();
        router.replace("/login");
        return;
      }
      setError(err instanceof Error ? err.message : "Could not load plans.");
    } finally {
      setLoading(false);
    }
  }, [token, router]);

  useEffect(() => {
    void load();
  }, [load]);

  if (!token) return <p>Checking your login…</p>;
  if (loading || wsLoading) return <p>Loading plans…</p>;
  if (error)
    return (
      <>
        <p className="error" role="alert">
          {error}
        </p>
        <button type="button" className="button" onClick={() => void load()}>
          Try again
        </button>
      </>
    );

  return (
    <>
      <h1>Plans</h1>
      <WorkspacePicker
        workspaces={workspaces}
        selectedId={selectedId}
        onChange={setSelectedId}
      />
      {workspaces.length === 0 && (
        <p className="warning">
          No workspace found — create one in the admin panel first. You can
          still browse plans, but checkout needs a workspace.
        </p>
      )}
      {plans.length === 0 && <p>No plans are available right now.</p>}
      <div className="plan-grid">
        {plans.map((plan) => (
          <article key={plan.id} className="card">
            <h2>{plan.name}</h2>
            <p className="muted">{plan.code}</p>
            {plan.description && <p>{plan.description}</p>}
            <p>
              {plan.trial_days > 0
                ? `${plan.trial_days}-day free trial`
                : "No trial"}
            </p>
            <h3>Prices</h3>
            {plan.prices.length === 0 && (
              <p className="muted">No prices for this plan.</p>
            )}
            {plan.prices.map((price) => (
              <div key={price.id} className="price-row">
                <span>
                  {formatMoney(price.amount_minor, price.currency)} /{" "}
                  {price.billing_interval}
                  {!price.purchasable && (
                    <span className="muted">
                      {" "}
                      — Not purchasable via SSLCOMMERZ (BDT only)
                    </span>
                  )}
                </span>
                {price.purchasable ? (
                  <Link
                    href={`/app/billing/checkout?plan_price_id=${price.id}`}
                    className="button"
                  >
                    Choose
                  </Link>
                ) : (
                  <button type="button" className="button" disabled>
                    Choose
                  </button>
                )}
              </div>
            ))}
            <h3>What&rsquo;s included</h3>
            {plan.entitlements.length === 0 ? (
              <p className="muted">No entitlements listed.</p>
            ) : (
              <ul>
                {plan.entitlements.map((e) => (
                  <li key={e.feature_key}>
                    {e.feature_key}:{" "}
                    {!e.is_enabled
                      ? "Disabled"
                      : e.limit_value !== null
                        ? `Limit ${e.limit_value}`
                        : "Enabled"}
                  </li>
                ))}
              </ul>
            )}
          </article>
        ))}
      </div>
      {selectedId && (
        <p>
          <Link href="/app/billing/status">Check payment status</Link>
        </p>
      )}
    </>
  );
}
