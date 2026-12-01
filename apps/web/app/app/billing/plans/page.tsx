"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import {
  ApiError,
  apiGet,
  formatMoney,
  type Plan,
  type PlansResponse,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import { useToast } from "@/lib/toast";
import { useWorkspaces, WorkspacePicker } from "@/lib/useWorkspaces";

export default function PlansPage() {
  const user = useRequireLogin();
  const { toast } = useToast();
  const { workspaces, selectedId, setSelectedId, loading: wsLoading } =
    useWorkspaces();
  const [plans, setPlans] = useState<Plan[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!user) return;
    setLoading(true);
    setError(null);
    try {
      const res = await apiGet<PlansResponse>("/billing/plans");
      setPlans(res.plans);
    } catch (err) {
      // A 401 is handled centrally (session-expired toast + redirect).
      if (err instanceof ApiError && err.status === 401) return;
      const message =
        err instanceof Error ? err.message : "Could not load plans.";
      setError(message);
      toast("error", message);
    } finally {
      setLoading(false);
    }
  }, [user, toast]);

  useEffect(() => {
    void load();
  }, [load]);

  if (!user) return <p className="mx-auto max-w-6xl px-4 py-12 sm:px-6">Checking your login…</p>;
  if (loading || wsLoading) return <p className="mx-auto max-w-6xl px-4 py-12 sm:px-6">Loading plans…</p>;
  if (error)
    return (
      <>
        <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700" role="alert">
          {error}
        </p>
        <button type="button" className="inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50" onClick={() => void load()}>
          Try again
        </button>
      </>
    );

  return (
    <section className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
      <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">Plans</h1>
      <WorkspacePicker
        workspaces={workspaces}
        selectedId={selectedId}
        onChange={setSelectedId}
      />
      {workspaces.length === 0 && (
        <p className="rounded-[20px] bg-lilac-deep/70 px-5 py-4 text-sm font-bold text-plum-dark">
          No workspace found — create one in the admin panel first. You can
          still browse plans, but checkout needs a workspace.
        </p>
      )}
      {plans.length === 0 && <p>No plans are available right now.</p>}
      <div className="mt-6 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
        {plans.map((plan) => (
          <article key={plan.id} className="rounded-[24px] bg-white p-6 shadow-sm flex flex-col">
            <h2 className="text-xl font-extrabold text-plum-dark">{plan.name}</h2>
            <p className="text-sm font-medium text-plum-mid">{plan.code}</p>
            {plan.description && <p>{plan.description}</p>}
            <p className="mt-2 text-sm font-bold text-plum-dark">
              {plan.trial_days > 0
                ? `${plan.trial_days}-day free trial`
                : "No trial"}
            </p>
            <h3 className="mt-5 text-sm font-extrabold tracking-wide text-plum-dark uppercase">Prices</h3>
            {plan.prices.length === 0 && (
              <p className="text-sm font-medium text-plum-mid">No prices for this plan.</p>
            )}
            {plan.prices.map((price) => (
              <div key={price.id} className="mt-3 flex items-center justify-between gap-3 rounded-2xl bg-lilac px-4 py-3">
                <span>
                  {formatMoney(price.amount_minor, price.currency)} /{" "}
                  {price.billing_interval}
                  {!price.purchasable && (
                    <span className="text-sm font-medium text-plum-mid">
                      {" "}
                      — Not purchasable via SSLCOMMERZ (BDT only)
                    </span>
                  )}
                </span>
                {price.purchasable ? (
                  <Link
                    href={`/app/billing/checkout?plan_price_id=${price.id}`}
                    className="inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50"
                  >
                    Choose
                  </Link>
                ) : (
                  <button type="button" className="inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50" disabled>
                    Choose
                  </button>
                )}
              </div>
            ))}
            <h3 className="mt-5 text-sm font-extrabold tracking-wide text-plum-dark uppercase">What&rsquo;s included</h3>
            {plan.entitlements.length === 0 ? (
              <p className="text-sm font-medium text-plum-mid">No entitlements listed.</p>
            ) : (
              <ul className="mt-2 space-y-1.5 text-sm font-medium text-plum-mid">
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
    </section>
  );
}
