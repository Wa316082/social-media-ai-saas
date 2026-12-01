"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import {
  ApiError,
  apiGet,
  formatMoney,
  type Payment,
  type PaymentsResponse,
  type Plan,
  type PlanPrice,
  type PlansResponse,
  type Subscription,
  type SubscriptionResponse,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import {
  featureLabel,
  formatDate,
  formatEntitlementValue,
  statusPillClass,
} from "@/lib/entitlements";
import { useToast } from "@/lib/toast";
import { useWorkspaces } from "@/lib/useWorkspaces";
import CreateWorkspaceForm from "@/components/CreateWorkspaceForm";

const btnDark =
  "inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50";
const btnLight =
  "inline-flex min-h-11 items-center justify-center rounded-full bg-white px-5 py-2.5 text-sm font-bold text-plum-dark shadow-sm transition hover:bg-lilac-deep";

/** First price a customer can actually buy, if the plan has one. */
function firstPurchasablePrice(plan: Plan): PlanPrice | null {
  return plan.prices.find((p) => p.purchasable) ?? null;
}

function PlanCard({
  plan,
  featured,
  isCurrent,
}: {
  plan: Plan;
  featured: boolean;
  isCurrent: boolean;
}) {
  const price = firstPurchasablePrice(plan);
  const otherPrices = plan.prices.filter((p) => p !== price);
  const cardCls = featured
    ? "rounded-[24px] bg-plum-dark p-6 text-white shadow-md sm:p-7"
    : "rounded-[24px] bg-white p-6 shadow-sm sm:p-7";
  const mutedCls = featured ? "text-white/70" : "text-plum-mid";
  const headingCls = featured ? "text-white" : "text-plum-dark";

  return (
    <article className={`${cardCls} flex flex-col`}>
      <div className="flex items-start justify-between gap-3">
        <h2 className={`text-xl font-extrabold ${headingCls}`}>{plan.name}</h2>
        {isCurrent ? (
          <span className="shrink-0 rounded-full bg-mint px-3 py-1 text-xs font-extrabold text-plum-dark">
            Current plan
          </span>
        ) : featured ? (
          <span className="shrink-0 rounded-full bg-lavender px-3 py-1 text-xs font-extrabold text-plum-dark">
            Most popular
          </span>
        ) : null}
      </div>
      {plan.description && (
        <p className={`mt-1 text-sm font-medium ${mutedCls}`}>{plan.description}</p>
      )}
      {plan.trial_days > 0 && (
        <p className="mt-3">
          <span
            className={`rounded-full px-3 py-1 text-xs font-extrabold ${
              featured ? "bg-white/15 text-white" : "bg-lilac text-plum-dark"
            }`}
          >
            {plan.trial_days}-day free trial
          </span>
        </p>
      )}

      {price ? (
        <p className="mt-5">
          <span className={`text-4xl font-extrabold tracking-tight ${headingCls}`}>
            {formatMoney(price.amount_minor, price.currency)}
          </span>{" "}
          <span className={`text-sm font-bold ${mutedCls}`}>
            / {price.billing_interval}
          </span>
        </p>
      ) : (
        <p className={`mt-5 text-sm font-bold ${mutedCls}`}>
          No purchasable price for this plan right now.
        </p>
      )}

      {otherPrices.length > 0 && (
        <ul className="mt-3 space-y-1 text-sm font-medium">
          {otherPrices.map((p) => (
            <li key={p.id} className="flex items-center justify-between gap-2">
              <span className={mutedCls}>
                {formatMoney(p.amount_minor, p.currency)} / {p.billing_interval}
                {!p.purchasable && " — not purchasable"}
              </span>
              {p.purchasable && (
                <Link
                  href={`/app/billing/checkout?plan_price_id=${p.id}`}
                  className={`font-bold underline ${featured ? "text-white" : "text-purple"}`}
                >
                  Choose
                </Link>
              )}
            </li>
          ))}
        </ul>
      )}

      <h3
        className={`mt-6 text-xs font-extrabold tracking-wide uppercase ${mutedCls}`}
      >
        What&rsquo;s included
      </h3>
      {plan.entitlements.length === 0 ? (
        <p className={`mt-2 text-sm font-medium ${mutedCls}`}>
          No entitlements listed for this plan.
        </p>
      ) : (
        <ul className="mt-2 flex-1 space-y-1.5 text-sm font-medium">
          {plan.entitlements.map((e) => {
            const value = formatEntitlementValue(e);
            return (
              <li key={e.feature_key} className={value === null ? "line-through opacity-60" : ""}>
                <span className={featured && value !== null ? "text-white/90" : mutedCls}>
                  {featureLabel(e.feature_key)}
                  {value !== null ? `: ${value}` : " — not included"}
                </span>
              </li>
            );
          })}
        </ul>
      )}

      {price ? (
        <Link
          href={`/app/billing/checkout?plan_price_id=${price.id}`}
          className={`mt-6 w-full ${featured ? "inline-flex min-h-11 items-center justify-center rounded-full bg-white px-5 py-2.5 text-sm font-bold text-plum-dark shadow-sm transition hover:bg-lilac" : btnDark}`}
        >
          {isCurrent ? "Change plan" : "Choose plan"}
        </Link>
      ) : (
        <button type="button" disabled className={`mt-6 w-full ${btnDark}`}>
          Not available
        </button>
      )}
    </article>
  );
}

export default function PlansPage() {
  const user = useRequireLogin();
  const { toast } = useToast();
  const {
    workspaces,
    selectedId,
    selected,
    loading: wsLoading,
  } = useWorkspaces();

  const [plans, setPlans] = useState<Plan[]>([]);
  const [subscription, setSubscription] = useState<Subscription | null>(null);
  const [trialAvailable, setTrialAvailable] = useState(false);
  const [payments, setPayments] = useState<Payment[]>([]);
  const [paymentsTotal, setPaymentsTotal] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!user) return;
    setLoading(true);
    setError(null);
    try {
      const plansRes = await apiGet<PlansResponse>("/billing/plans");
      setPlans(plansRes.plans);
      if (selectedId) {
        const [subRes, payRes] = await Promise.all([
          apiGet<SubscriptionResponse>(
            `/workspaces/${selectedId}/billing/subscription`,
          ),
          apiGet<PaymentsResponse>(
            `/workspaces/${selectedId}/billing/payments`,
          ),
        ]);
        setSubscription(subRes.data);
        setTrialAvailable(subRes.trial_available);
        setPayments(payRes.payments.data);
        setPaymentsTotal(payRes.payments.total);
      } else {
        setSubscription(null);
        setTrialAvailable(false);
        setPayments([]);
        setPaymentsTotal(0);
      }
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      const message =
        err instanceof Error ? err.message : "Could not load billing.";
      setError(message);
      toast("error", message);
    } finally {
      setLoading(false);
    }
  }, [user, selectedId, toast]);

  useEffect(() => {
    void load();
  }, [load]);

  if (!user) {
    return (
      <div className="py-8 text-center">
        <p className="text-sm font-bold text-plum-mid">Checking your login…</p>
      </div>
    );
  }

  // Featured = the current plan when there is one, else the middle plan.
  const featuredId =
    subscription?.plan?.id ??
    (plans.length > 0 ? plans[Math.floor(plans.length / 2)].id : null);

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          Billing
        </h1>
        <p className="mt-2 max-w-2xl text-sm font-bold text-plum-mid">
          Your subscription, plans and payment history
          {selected ? ` for ${selected.name}` : ""} — all in one place.
        </p>
      </header>

      {error && (
        <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7" role="alert">
          <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
            {error}
          </p>
          <button type="button" onClick={() => void load()} className={`${btnDark} mt-4`}>
            Try again
          </button>
        </section>
      )}

      {!wsLoading && workspaces.length === 0 && <CreateWorkspaceForm />}

      {loading || wsLoading ? (
        <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
          {[0, 1, 2].map((i) => (
            <div
              key={i}
              className="animate-pulse rounded-[24px] bg-white p-6 shadow-sm"
            >
              <div className="h-6 w-32 rounded-full bg-mist" />
              <div className="mt-4 h-9 w-40 rounded-full bg-mist" />
              <div className="mt-4 h-4 w-full rounded-full bg-mist" />
              <div className="mt-2 h-4 w-5/6 rounded-full bg-mist" />
              <div className="mt-2 h-4 w-2/3 rounded-full bg-mist" />
              <div className="mt-6 h-11 w-full rounded-full bg-mist" />
            </div>
          ))}
        </div>
      ) : (
        <>
          {/* Current subscription */}
          <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <h2 className="text-xl font-extrabold text-plum-dark">
                Current subscription
              </h2>
              {subscription && (
                <span
                  className={`rounded-full px-3 py-1 text-xs font-extrabold ${statusPillClass(subscription.status)}`}
                >
                  {subscription.status}
                </span>
              )}
            </div>
            {subscription ? (
              <>
                <p className="mt-3 text-2xl font-extrabold text-plum-dark">
                  {subscription.plan?.name ?? "No plan"}
                </p>
                <p className="mt-1 text-sm font-medium text-plum-mid">
                  {formatMoney(
                    subscription.price.amount_minor,
                    subscription.price.currency,
                  )}{" "}
                  / {subscription.price.billing_interval} · Ref{" "}
                  {subscription.reference}
                </p>
                {subscription.current_period_starts_at && (
                  <p className="mt-2 text-sm font-medium text-plum-mid">
                    Current period:{" "}
                    {formatDate(subscription.current_period_starts_at)} →{" "}
                    {formatDate(subscription.current_period_ends_at)}
                  </p>
                )}
                {subscription.trial_ends_at && (
                  <p className="mt-1 text-sm font-medium text-plum-mid">
                    Trial ends: {formatDate(subscription.trial_ends_at)}
                  </p>
                )}
                <div className="mt-5 flex flex-wrap gap-2">
                  <Link
                    href={`/app/billing/checkout?plan_price_id=${subscription.price.id}`}
                    className={btnDark}
                  >
                    Renew
                  </Link>
                  <Link href="/app/billing/status" className={btnLight}>
                    Check payment status
                  </Link>
                </div>
              </>
            ) : (
              <>
                <p className="mt-3 text-sm font-medium text-plum-mid">
                  No subscription for this workspace yet. Pick a plan below
                  {trialAvailable ? " — a free trial is available" : ""}.
                </p>
                <div className="mt-5">
                  <Link href="/app/billing/status" className={btnLight}>
                    Check payment status
                  </Link>
                </div>
              </>
            )}
          </section>

          {/* Plans */}
          {plans.length === 0 ? (
            <section className="rounded-[24px] bg-white p-6 text-center shadow-sm sm:p-7">
              <p className="text-sm font-bold text-plum-mid">
                No plans are available right now.
              </p>
            </section>
          ) : (
            <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
              {plans.map((plan) => (
                <PlanCard
                  key={plan.id}
                  plan={plan}
                  featured={plan.id === featuredId}
                  isCurrent={plan.id === subscription?.plan?.id}
                />
              ))}
            </div>
          )}

          {/* Payment history */}
          <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <h2 className="text-xl font-extrabold text-plum-dark">
                Payment history
              </h2>
              {paymentsTotal > 0 && (
                <span className="rounded-full bg-lilac px-3 py-1 text-xs font-extrabold text-plum-dark">
                  {paymentsTotal} {paymentsTotal === 1 ? "payment" : "payments"}
                </span>
              )}
            </div>
            {payments.length === 0 ? (
              <p className="mt-3 text-sm font-medium text-plum-mid">
                No payments recorded for this workspace yet. Once you pay,
                every verified payment shows up here.
              </p>
            ) : (
              <div className="mt-4 overflow-x-auto">
                <table className="w-full min-w-[640px] text-left text-sm [&_td]:px-4 [&_td]:py-3 [&_td]:font-medium [&_td]:text-plum-mid [&_th]:px-4 [&_th]:py-3 [&_th]:font-extrabold [&_tr]:border-t [&_tr]:border-mist">
                  <thead className="bg-lilac text-plum-dark">
                    <tr>
                      <th>Date</th>
                      <th>Plan</th>
                      <th>Amount</th>
                      <th>Status</th>
                      <th>Fulfilment</th>
                    </tr>
                  </thead>
                  <tbody>
                    {payments.map((p) => (
                      <tr key={p.transaction_id}>
                        <td>{formatDate(p.created_at)}</td>
                        <td>{p.plan_name ?? "—"}</td>
                        <td>{formatMoney(p.amount_minor, p.currency)}</td>
                        <td>
                          <span
                            className={`rounded-full px-3 py-1 text-xs font-extrabold ${statusPillClass(p.status)}`}
                          >
                            {p.status}
                          </span>
                        </td>
                        <td>
                          <span
                            className={`rounded-full px-3 py-1 text-xs font-extrabold ${statusPillClass(p.fulfillment_status)}`}
                          >
                            {p.fulfillment_status}
                          </span>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            <p className="mt-4 text-sm font-medium text-plum-mid">
              <Link href="/app/billing/status" className="font-bold text-purple underline">
                Check payment status
              </Link>{" "}
              — the status page polls the API until a payment is verified.
              Receipts are available from billing history in the API.
            </p>
          </section>
        </>
      )}
    </div>
  );
}
