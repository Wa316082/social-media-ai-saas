"use client";

import { Suspense, useCallback, useEffect, useRef, useState } from "react";
import { useSearchParams } from "next/navigation";
import Link from "next/link";
import {
  ApiError,
  apiGet,
  apiPost,
  formatMoney,
  type Payment,
  type PaymentsResponse,
  type PlansResponse,
  type Subscription,
  type SubscriptionResponse,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import {
  featureLabel,
  formatDate,
  formatEntitlementValue,
} from "@/lib/entitlements";
import { useToast } from "@/lib/toast";
import { useWorkspaces, WorkspacePicker } from "@/lib/useWorkspaces";
import CreateWorkspaceForm from "@/components/CreateWorkspaceForm";

const POLL_INTERVAL_MS = 3000;
const MAX_POLLS = 20; // ~60 seconds

function isSettled(
  subscription: Subscription | null,
  payments: Payment[],
  tranId: string | null,
): boolean {
  if (
    subscription &&
    (subscription.status === "active" || subscription.status === "trialing")
  ) {
    return true;
  }
  if (tranId) {
    const match = payments.find((p) => p.transaction_id === tranId);
    if (
      match &&
      (match.fulfillment_status === "applied" ||
        match.fulfillment_status === "held")
    ) {
      return true;
    }
  }
  return false;
}

function StatusContent() {
  const user = useRequireLogin();
  const { toast } = useToast();
  const searchParams = useSearchParams();
  const tranId = searchParams.get("tran_id");
  const result = searchParams.get("result");

  const {
    workspaces,
    selectedId,
    setSelectedId,
    loading: wsLoading,
    error: wsError,
  } = useWorkspaces();

  const [subscription, setSubscription] = useState<Subscription | null>(null);
  const [trialAvailable, setTrialAvailable] = useState(false);
  const [payments, setPayments] = useState<Payment[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [polling, setPolling] = useState(false);
  const [pollsDone, setPollsDone] = useState(0);
  const [trialBusy, setTrialBusy] = useState(false);
  const [trialMessage, setTrialMessage] = useState<string | null>(null);
  const pollsRef = useRef(0);
  // Each outcome toast fires at most once per page visit.
  const settledToastRef = useRef(false);
  const unsettledToastRef = useRef(false);
  const resultToastRef = useRef(false);

  // The gateway reporting fail/cancel is not a verified payment — but it
  // is a definite outcome worth one toast (the polling below confirms
  // the verified state separately).
  useEffect(() => {
    if (
      !resultToastRef.current &&
      (result === "fail" || result === "cancel")
    ) {
      resultToastRef.current = true;
      toast(
        "error",
        `The payment was not completed (gateway reported: ${result}).`,
      );
    }
  }, [result, toast]);

  const fetchStatus = useCallback(async (): Promise<boolean> => {
    if (!selectedId) return false;
    try {
      const [subRes, payRes] = await Promise.all([
        apiGet<SubscriptionResponse>(
          `/workspaces/${selectedId}/billing/subscription`,
        ),
        apiGet<PaymentsResponse>(
          `/workspaces/${selectedId}/billing/payments`,
        ),
      ]);
      setSubscription(subRes.data);
      // trial_available is top-level on this endpoint (and also inside data).
      setTrialAvailable(subRes.trial_available);
      setPayments(payRes.payments.data);
      setError(null);
      return isSettled(subRes.data, payRes.payments.data, tranId);
    } catch (err) {
      // A 401 is handled centrally (session-expired toast + redirect).
      if (err instanceof ApiError && err.status === 401) {
        return true; // stop polling — we are leaving the page
      }
      setError(err instanceof Error ? err.message : "Could not load status.");
      return false;
    }
  }, [selectedId, tranId]);

  // Poll every 3s (up to ~60s) until the subscription/payment is verified.
  useEffect(() => {
    if (!user || !selectedId) return;
    pollsRef.current = 0;
    setPollsDone(0);
    setLoading(true);
    setPolling(true);
    let stopped = false;

    const tick = async () => {
      if (stopped) return;
      pollsRef.current += 1;
      setPollsDone(pollsRef.current);
      const settled = await fetchStatus();
      setLoading(false);
      if (settled) {
        // Only toast when this visit is verifying a payment (a gateway
        // return or a transaction id) — opening the page with an already
        // active subscription is not a payment event.
        if (
          !settledToastRef.current &&
          (tranId !== null || result !== null)
        ) {
          settledToastRef.current = true;
          toast("success", "Payment confirmed — your subscription is active.");
        }
        stopped = true;
        setPolling(false);
      } else if (pollsRef.current >= MAX_POLLS) {
        if (!unsettledToastRef.current) {
          unsettledToastRef.current = true;
          toast(
            "error",
            "Verification has not completed yet — the payment may still be processing.",
          );
        }
        stopped = true;
        setPolling(false);
      }
    };

    void tick();
    const timer = setInterval(() => void tick(), POLL_INTERVAL_MS);
    return () => {
      stopped = true;
      clearInterval(timer);
    };
  }, [user, selectedId, fetchStatus, tranId, result, toast]);

  async function startTrial() {
    if (!selectedId) return;
    setTrialBusy(true);
    setTrialMessage(null);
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
      setTrialMessage(message);
      toast("success", message);
    } catch (err) {
      // A 401 is handled centrally (session-expired toast + redirect).
      if (err instanceof ApiError && err.status === 401) {
        return;
      }
      const message =
        err instanceof Error ? err.message : "Could not start the trial.";
      setError(message);
      toast("error", message);
    } finally {
      setTrialBusy(false);
    }
  }

  if (!user) return <p className="py-8 text-center text-sm font-bold text-plum-mid">Checking your login…</p>;
  if (wsLoading) return <p className="py-8 text-center text-sm font-bold text-plum-mid">Loading…</p>;
  if (wsError) return <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">{wsError}</p>;

  if (workspaces.length === 0) {
    return (
      <div className="space-y-6">
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">Payment status</h1>
        <p className="text-sm font-bold text-plum-mid">
          Payment status needs a workspace — create one below, then check
          again.
        </p>
        <CreateWorkspaceForm />
      </div>
    );
  }

  const matchingPayment = tranId
    ? payments.find((p) => p.transaction_id === tranId)
    : undefined;

  return (
    <section className="space-y-6">
      <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">Payment status</h1>
      <p className="rounded-[20px] bg-lilac-deep/70 px-5 py-4 text-sm font-bold text-plum-dark" role="alert">
        A redirect back here is not proof of payment — the status below comes
        from the API after server-side verification.
      </p>
      {result && (
        <p>
          Gateway redirect result: <strong>{result}</strong> (this is only
          what the payment page reported, not a verified payment).
        </p>
      )}
      {tranId && (
        <p>
          Transaction: <strong>{tranId}</strong>
          {matchingPayment?.is_test ? (
            <span className="ml-2 rounded-full bg-amber-400 px-2 py-0.5 text-xs font-extrabold text-plum-dark">
              TEST — no real money was charged
            </span>
          ) : null}
        </p>
      )}
      <WorkspacePicker
        workspaces={workspaces}
        selectedId={selectedId}
        onChange={setSelectedId}
      />
      {error && (
        <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700" role="alert">
          {error}
        </p>
      )}
      {trialMessage && <p className="rounded-2xl bg-mint/70 px-4 py-3 text-sm font-bold text-plum-dark">{trialMessage}</p>}
      {loading && <p>Checking with the API…</p>}
      {!loading && polling && (
        <p>
          Still verifying… (check {pollsDone} of {MAX_POLLS}, every 3s)
        </p>
      )}
      {!loading && !polling && !isSettled(subscription, payments, tranId) && (
        <p className="text-sm font-medium text-plum-mid">
          Verification has not completed yet. The payment may still be
          processing — refresh this page to check again.
        </p>
      )}

      <h2 className="mt-8 text-2xl font-extrabold text-plum-dark">Subscription</h2>
      {subscription ? (
        <div className="mt-4 rounded-[24px] bg-white p-6 shadow-sm">
          <p>
            Status: <strong>{subscription.status}</strong>
            {subscription.plan ? ` — ${subscription.plan.name}` : " — no plan"}
          </p>
          <p>
            Price:{" "}
            {formatMoney(
              subscription.price.amount_minor,
              subscription.price.currency,
            )}{" "}
            / {subscription.price.billing_interval}
          </p>
          <p>Reference: {subscription.reference}</p>
          {subscription.current_period_starts_at && (
            <p>
              Current period: {formatDate(subscription.current_period_starts_at)} →{" "}
              {formatDate(subscription.current_period_ends_at)}
            </p>
          )}
          {subscription.trial_ends_at && (
            <p>Trial ends: {formatDate(subscription.trial_ends_at)}</p>
          )}
          {subscription.entitlements.length > 0 && (
            <ul className="mt-2 space-y-1 text-sm font-medium text-plum-mid">
              {subscription.entitlements.map((e) => {
                const value = formatEntitlementValue(e);
                return (
                  <li key={e.feature_key} className={value === null ? "line-through opacity-60" : ""}>
                    {featureLabel(e.feature_key)}
                    {value !== null ? `: ${value}` : " — not included"}
                  </li>
                );
              })}
            </ul>
          )}
          <p>
            <Link
              href={`/app/billing/checkout?plan_price_id=${subscription.price.id}`}
              className="inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50"
            >
              Renew
            </Link>
          </p>
        </div>
      ) : (
        <p>No subscription for this workspace yet.</p>
      )}

      {trialAvailable && (
        <div className="mt-4 rounded-[24px] bg-white p-6 shadow-sm">
          <h2 className="text-xl font-extrabold text-plum-dark">Free trial available</h2>
          <p>
            This workspace has never had a subscription, so you can start a
            free trial on a trial-eligible plan.
          </p>
          <button
            type="button"
            className="inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50"
            disabled={trialBusy}
            onClick={() => void startTrial()}
          >
            {trialBusy ? "Starting trial…" : "Start trial"}
          </button>
        </div>
      )}

      <h2 className="mt-8 text-2xl font-extrabold text-plum-dark">Payments</h2>
      {payments.length === 0 ? (
        <p>No payments recorded for this workspace yet.</p>
      ) : (
        <div className="mt-4 overflow-x-auto rounded-[24px] bg-white shadow-sm [&_td]:px-4 [&_td]:py-3 [&_td]:font-medium [&_td]:text-plum-mid [&_th]:px-4 [&_th]:py-3 [&_th]:font-extrabold [&_tr]:border-t [&_tr]:border-mist">
      <table className="w-full min-w-[640px] text-left text-sm">
          <thead className="bg-lilac text-plum-dark">
            <tr>
              <th>Transaction</th>
              <th>Plan</th>
              <th>Amount</th>
              <th>Status</th>
              <th>Fulfilment</th>
              <th>Created</th>
            </tr>
          </thead>
          <tbody>
            {payments.map((p) => (
              <tr
                key={p.transaction_id}
                className={
                  tranId && p.transaction_id === tranId ? "bg-lilac-deep/50" : ""
                }
              >
                <td>{p.transaction_id}</td>
                <td>{p.plan_name ?? "—"}</td>
                <td>{formatMoney(p.amount_minor, p.currency)}</td>
                <td>
                  {p.status}
                  {p.is_test ? (
                    <span className="ml-2 rounded-full bg-amber-400 px-2 py-0.5 text-xs font-extrabold text-plum-dark">
                      TEST
                    </span>
                  ) : null}
                </td>
                <td>{p.fulfillment_status}</td>
                <td>{formatDate(p.created_at)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      )}
      {tranId && !matchingPayment && !polling && (
        <p className="text-sm font-medium text-plum-mid">
          No payment with transaction {tranId} has been recorded for this
          workspace yet.
        </p>
      )}
      <p className="text-sm font-medium text-plum-mid">
        Receipts and full billing history are available via the API: GET
        /workspaces/{selectedId}/billing/history
      </p>
      <p>
        <Link href="/app/billing/plans">Back to plans</Link>
      </p>
    </section>
  );
}

export default function StatusPage() {
  return (
    <Suspense fallback={<p>Loading status…</p>}>
      <StatusContent />
    </Suspense>
  );
}
