"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import {
  ApiError,
  apiGet,
  apiPost,
  formatMoney,
  type Payment,
  type PaymentsResponse,
  type PlansResponse,
  type Post,
  type PostsResponse,
  type Subscription,
  type SubscriptionResponse,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import {
  connectedAccountsLimit,
  daysUntil,
  formatDate,
  postStatusPillClass,
  statusPillClass,
} from "@/lib/entitlements";
import { useToast } from "@/lib/toast";
import { useWorkspaces } from "@/lib/useWorkspaces";
import CreateWorkspaceForm from "@/components/CreateWorkspaceForm";

const btnDark =
  "inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50";
const btnLight =
  "inline-flex min-h-11 items-center justify-center rounded-full bg-white px-5 py-2.5 text-sm font-bold text-plum-dark shadow-sm transition hover:bg-lilac-deep";

function greetingFor(hour: number): string {
  if (hour < 12) return "Good morning";
  if (hour < 18) return "Good afternoon";
  return "Good evening";
}

function SkeletonCard() {
  return (
    <div className="animate-pulse rounded-[24px] bg-white p-6 shadow-sm">
      <div className="h-4 w-32 rounded-full bg-mist" />
      <div className="mt-4 h-6 w-48 rounded-full bg-mist" />
      <div className="mt-3 h-4 w-64 rounded-full bg-mist" />
    </div>
  );
}

export default function DashboardPage() {
  const user = useRequireLogin();
  const { toast } = useToast();
  const {
    workspaces,
    selectedId,
    selected,
    loading: wsLoading,
  } = useWorkspaces();

  const [subscription, setSubscription] = useState<Subscription | null>(null);
  const [trialAvailable, setTrialAvailable] = useState(false);
  const [payments, setPayments] = useState<Payment[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [trialBusy, setTrialBusy] = useState(false);

  /**
   * Live content summary (Module 10). Loaded separately from the main
   * dashboard data on purpose: if the posts endpoint is unavailable,
   * the card shows that honestly instead of taking the whole
   * dashboard down with it. Counts come from the first page of posts.
   */
  const [postsSummary, setPostsSummary] = useState<{
    scheduled: number;
    publishedThisMonth: number;
    total: number;
    latest: Post | null;
    failed: boolean;
  } | null>(null);

  useEffect(() => {
    if (!user || !selectedId) return;
    let cancelled = false;
    apiGet<PostsResponse>(`/workspaces/${selectedId}/content/posts`)
      .then((res) => {
        if (cancelled) return;
        const now = new Date();
        const page = res.posts.data;
        setPostsSummary({
          scheduled: page.filter((p) => p.status === "scheduled").length,
          publishedThisMonth: page.filter(
            (p) =>
              p.status === "published" &&
              p.published_at &&
              new Date(p.published_at).getMonth() === now.getMonth() &&
              new Date(p.published_at).getFullYear() === now.getFullYear(),
          ).length,
          total: res.posts.total,
          latest: page[0] ?? null,
          failed: false,
        });
      })
      .catch(() => {
        if (!cancelled) {
          setPostsSummary({
            scheduled: 0,
            publishedThisMonth: 0,
            total: 0,
            latest: null,
            failed: true,
          });
        }
      });
    return () => {
      cancelled = true;
    };
  }, [user, selectedId]);

  const load = useCallback(async () => {
    if (!user || !selectedId) {
      setLoading(false);
      return;
    }
    setLoading(true);
    setError(null);
    try {
      const [subRes, payRes] = await Promise.all([
        apiGet<SubscriptionResponse>(
          `/workspaces/${selectedId}/billing/subscription`,
        ),
        apiGet<PaymentsResponse>(`/workspaces/${selectedId}/billing/payments`),
      ]);
      setSubscription(subRes.data);
      setTrialAvailable(subRes.trial_available);
      setPayments(payRes.payments.data);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      const message =
        err instanceof Error ? err.message : "Could not load your dashboard.";
      setError(message);
      toast("error", message);
    } finally {
      setLoading(false);
    }
  }, [user, selectedId, toast]);

  useEffect(() => {
    void load();
  }, [load]);

  async function startTrial() {
    if (!selectedId) return;
    setTrialBusy(true);
    setError(null);
    try {
      const { plans } = await apiGet<PlansResponse>("/billing/plans");
      const trialPrice = plans
        .filter((plan) => plan.trial_days >= 1)
        .flatMap((plan) => plan.prices)
        .find((price) => price.purchasable);
      if (!trialPrice) {
        setError("No trial-eligible plan price is available.");
        return;
      }
      const res = await apiPost<SubscriptionResponse>(
        `/workspaces/${selectedId}/billing/trial`,
        { plan_price_id: trialPrice.id },
      );
      setSubscription(res.data);
      setTrialAvailable(false);
      const message = `Trial started${res.data?.plan ? ` on ${res.data.plan.name}` : ""}.`;
      toast("success", message);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      const message =
        err instanceof Error ? err.message : "Could not start the trial.";
      setError(message);
      toast("error", message);
    } finally {
      setTrialBusy(false);
    }
  }

  if (!user) {
    return (
      <div className="py-8 text-center">
        <p className="text-sm font-bold text-plum-mid">Checking your login…</p>
      </div>
    );
  }

  const now = new Date();
  const firstName = user.name.split(" ")[0] ?? user.name;
  const dateLine = now.toLocaleDateString("en-GB", {
    weekday: "long",
    day: "numeric",
    month: "long",
    year: "numeric",
  });
  const latestPayment = payments[0] ?? null;
  const accountsLimit = connectedAccountsLimit(subscription?.entitlements);
  const trialDaysLeft =
    subscription?.status === "trialing"
      ? daysUntil(subscription.trial_ends_at)
      : null;

  return (
    <div className="space-y-6">
      {/* Header */}
      <header>
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          {greetingFor(now.getHours())}, {firstName}
        </h1>
        <p className="mt-2 text-sm font-bold text-plum-mid">
          {dateLine}
          {selected ? ` · ${selected.name}` : ""}
        </p>
      </header>

      {error && (
        <div className="rounded-[24px] bg-white p-6 shadow-sm" role="alert">
          <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
            {error}
          </p>
          <button type="button" onClick={() => void load()} className={`${btnDark} mt-4`}>
            Try again
          </button>
        </div>
      )}

      {/* No workspace yet — onboarding first */}
      {!wsLoading && workspaces.length === 0 && (
        <CreateWorkspaceForm />
      )}

      {wsLoading || loading ? (
        <div className="grid gap-5 md:grid-cols-2">
          <SkeletonCard />
          <SkeletonCard />
          <SkeletonCard />
          <SkeletonCard />
        </div>
      ) : (
        selected && (
          <div className="grid gap-5 md:grid-cols-2">
            {/* Subscription */}
            <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
              <div className="flex items-start justify-between gap-3">
                <h2 className="text-xl font-extrabold text-plum-dark">
                  Your subscription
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
                    / {subscription.price.billing_interval}
                  </p>
                  {subscription.current_period_starts_at && (
                    <p className="mt-3 text-sm font-medium text-plum-mid">
                      Current period:{" "}
                      {formatDate(subscription.current_period_starts_at)} →{" "}
                      {formatDate(subscription.current_period_ends_at)}
                    </p>
                  )}
                  {trialDaysLeft !== null && (
                    <p className="mt-1 text-sm font-bold text-plum-dark">
                      {trialDaysLeft === 0
                        ? "Trial ends today"
                        : `${trialDaysLeft} ${trialDaysLeft === 1 ? "day" : "days"} of trial left`}
                    </p>
                  )}
                  {subscription.cancel_at_period_end && (
                    <p className="mt-1 text-sm font-bold text-plum-dark">
                      Cancels at the end of this period.
                    </p>
                  )}
                </>
              ) : (
                <p className="mt-3 text-sm font-medium text-plum-mid">
                  No subscription yet — pick a plan to get started, or start
                  a free trial if one is available.
                </p>
              )}
              <div className="mt-5 flex flex-wrap gap-2">
                <Link href="/app/billing/plans" className={btnDark}>
                  View plans
                </Link>
                {trialAvailable && (
                  <button
                    type="button"
                    onClick={() => void startTrial()}
                    disabled={trialBusy}
                    className={btnLight}
                  >
                    {trialBusy ? "Starting trial…" : "Start free trial"}
                  </button>
                )}
              </div>
            </section>

            {/* Latest payment */}
            <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
              <h2 className="text-xl font-extrabold text-plum-dark">
                Latest payment
              </h2>
              {latestPayment ? (
                <>
                  <p className="mt-3 text-2xl font-extrabold text-plum-dark">
                    {formatMoney(
                      latestPayment.amount_minor,
                      latestPayment.currency,
                    )}
                  </p>
                  <p className="mt-1 text-sm font-medium text-plum-mid">
                    {latestPayment.plan_name ?? "Payment"} ·{" "}
                    {formatDate(latestPayment.created_at)}
                  </p>
                  <p className="mt-3 flex flex-wrap gap-2">
                    <span
                      className={`rounded-full px-3 py-1 text-xs font-extrabold ${statusPillClass(latestPayment.status)}`}
                    >
                      {latestPayment.status}
                    </span>
                    <span
                      className={`rounded-full px-3 py-1 text-xs font-extrabold ${statusPillClass(latestPayment.fulfillment_status)}`}
                    >
                      Fulfilment: {latestPayment.fulfillment_status}
                    </span>
                  </p>
                </>
              ) : (
                <p className="mt-3 text-sm font-medium text-plum-mid">
                  No payments yet for this workspace.
                </p>
              )}
              <div className="mt-5">
                <Link href="/app/billing/status" className={btnLight}>
                  Check payment status
                </Link>
              </div>
            </section>

            {/* Social accounts */}
            <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
              <h2 className="text-xl font-extrabold text-plum-dark">
                Social accounts
              </h2>
              <p className="mt-3 text-2xl font-extrabold text-plum-dark">
                Not connected yet
              </p>
              <p className="mt-1 text-sm font-medium text-plum-mid">
                No social accounts are connected to this workspace.
                Connect your first account — Facebook, Instagram,
                LinkedIn, X, Pinterest, TikTok and YouTube are ready.
              </p>
              {accountsLimit !== null && (
                <p className="mt-2 text-sm font-bold text-plum-dark">
                  Your plan includes up to {accountsLimit} connected{" "}
                  {accountsLimit === 1 ? "account" : "accounts"}.
                </p>
              )}
              <div className="mt-5">
                <Link href="/app/accounts" className={btnDark}>
                  Connect a social account
                </Link>
              </div>
            </section>

            {/* Content & scheduling (Module 10) — real data from GET /content/posts. */}
            <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
              <h2 className="text-xl font-extrabold text-plum-dark">
                Content &amp; scheduling
              </h2>
              {!postsSummary ? (
                <p className="mt-3 text-sm font-medium text-plum-mid">
                  Loading your posts…
                </p>
              ) : postsSummary.failed ? (
                <p className="mt-3 text-sm font-medium text-plum-mid">
                  Your posts couldn&apos;t be loaded right now — check them
                  on the content page.
                </p>
              ) : postsSummary.total === 0 ? (
                <p className="mt-3 text-sm font-medium text-plum-mid">
                  No posts yet — write your first post and it will show up
                  here.
                </p>
              ) : (
                <>
                  <p className="mt-3 text-2xl font-extrabold text-plum-dark">
                    {postsSummary.scheduled} scheduled ·{" "}
                    {postsSummary.publishedThisMonth} published this month
                  </p>
                  {postsSummary.latest && (
                    <>
                      <p className="mt-2 flex flex-wrap items-center gap-2">
                        <span
                          className={`rounded-full px-3 py-1 text-xs font-extrabold ${postStatusPillClass(postsSummary.latest.status)}`}
                        >
                          {postsSummary.latest.status}
                        </span>
                        <span className="text-xs font-bold text-plum-mid">
                          Latest post
                        </span>
                      </p>
                      <p className="mt-2 line-clamp-2 text-sm font-medium text-plum-mid">
                        {postsSummary.latest.text?.trim()
                          ? postsSummary.latest.text.length > 140
                            ? `${postsSummary.latest.text.slice(0, 140)}…`
                            : postsSummary.latest.text
                          : "Image post — no text."}
                      </p>
                    </>
                  )}
                </>
              )}
              <div className="mt-5 flex flex-wrap gap-2">
                <Link href="/app/content" className={btnDark}>
                  Create a post
                </Link>
                <Link href="/app/content" className={btnLight}>
                  View all posts
                </Link>
              </div>
            </section>
          </div>
        )
      )}

      {/* Workspace count + quick actions */}
      {!wsLoading && workspaces.length > 0 && (
        <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
          <h2 className="text-xl font-extrabold text-plum-dark">Workspaces</h2>
          <p className="mt-2 text-sm font-medium text-plum-mid">
            You have {workspaces.length}{" "}
            {workspaces.length === 1 ? "workspace" : "workspaces"}:{" "}
            {workspaces.map((w) => w.name).join(", ")}. Switch between them
            from the picker at the top of the page.
          </p>
          <div className="mt-5">
            <CreateWorkspaceForm compact />
          </div>
        </section>
      )}
    </div>
  );
}
