"use client";

import { Suspense, useCallback, useEffect, useRef, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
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
import { clearToken, useRequireLogin } from "@/lib/auth";
import { useWorkspaces, WorkspacePicker } from "@/lib/useWorkspaces";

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
  const token = useRequireLogin();
  const router = useRouter();
  const searchParams = useSearchParams();
  const tranId = searchParams.get("tran_id");
  const result = searchParams.get("result");

  const {
    workspaces,
    selectedId,
    setSelectedId,
    loading: wsLoading,
    error: wsError,
  } = useWorkspaces(token);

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
      if (err instanceof ApiError && err.status === 401) {
        clearToken();
        router.replace("/login");
        return true; // stop polling — we are leaving the page
      }
      setError(err instanceof Error ? err.message : "Could not load status.");
      return false;
    }
  }, [selectedId, tranId, router]);

  // Poll every 3s (up to ~60s) until the subscription/payment is verified.
  useEffect(() => {
    if (!token || !selectedId) return;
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
      if (settled || pollsRef.current >= MAX_POLLS) {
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
  }, [token, selectedId, fetchStatus]);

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
      setTrialMessage(
        `Trial started${res.data?.plan ? ` on ${res.data.plan.name}` : ""}.`,
      );
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        clearToken();
        router.replace("/login");
        return;
      }
      setError(err instanceof Error ? err.message : "Could not start the trial.");
    } finally {
      setTrialBusy(false);
    }
  }

  if (!token) return <p>Checking your login…</p>;
  if (wsLoading) return <p>Loading…</p>;
  if (wsError) return <p className="error">{wsError}</p>;

  if (workspaces.length === 0) {
    return (
      <>
        <h1>Payment status</h1>
        <p className="error">
          No workspace found — create one in the admin panel first.
        </p>
      </>
    );
  }

  const matchingPayment = tranId
    ? payments.find((p) => p.transaction_id === tranId)
    : undefined;

  return (
    <>
      <h1>Payment status</h1>
      <p className="warning" role="alert">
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
        </p>
      )}
      <WorkspacePicker
        workspaces={workspaces}
        selectedId={selectedId}
        onChange={setSelectedId}
      />
      {error && (
        <p className="error" role="alert">
          {error}
        </p>
      )}
      {trialMessage && <p className="success">{trialMessage}</p>}
      {loading && <p>Checking with the API…</p>}
      {!loading && polling && (
        <p>
          Still verifying… (check {pollsDone} of {MAX_POLLS}, every 3s)
        </p>
      )}
      {!loading && !polling && !isSettled(subscription, payments, tranId) && (
        <p className="muted">
          Verification has not completed yet. The payment may still be
          processing — refresh this page to check again.
        </p>
      )}

      <h2>Subscription</h2>
      {subscription ? (
        <div className="card">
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
              Current period: {subscription.current_period_starts_at} →{" "}
              {subscription.current_period_ends_at ?? "—"}
            </p>
          )}
          {subscription.trial_ends_at && (
            <p>Trial ends: {subscription.trial_ends_at}</p>
          )}
          {subscription.entitlements.length > 0 && (
            <ul>
              {subscription.entitlements.map((e) => (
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
          <p>
            <Link
              href={`/app/billing/checkout?plan_price_id=${subscription.price.id}`}
              className="button"
            >
              Renew
            </Link>
          </p>
        </div>
      ) : (
        <p>No subscription for this workspace yet.</p>
      )}

      {trialAvailable && (
        <div className="card">
          <h2>Free trial available</h2>
          <p>
            This workspace has never had a subscription, so you can start a
            free trial on a trial-eligible plan.
          </p>
          <button
            type="button"
            className="button"
            disabled={trialBusy}
            onClick={() => void startTrial()}
          >
            {trialBusy ? "Starting trial…" : "Start trial"}
          </button>
        </div>
      )}

      <h2>Payments</h2>
      {payments.length === 0 ? (
        <p>No payments recorded for this workspace yet.</p>
      ) : (
        <table>
          <thead>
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
                  tranId && p.transaction_id === tranId ? "highlight" : ""
                }
              >
                <td>{p.transaction_id}</td>
                <td>{p.plan_name ?? "—"}</td>
                <td>{formatMoney(p.amount_minor, p.currency)}</td>
                <td>{p.status}</td>
                <td>{p.fulfillment_status}</td>
                <td>{p.created_at ?? "—"}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {tranId && !matchingPayment && !polling && (
        <p className="muted">
          No payment with transaction {tranId} has been recorded for this
          workspace yet.
        </p>
      )}
      <p className="muted">
        Receipts and full billing history are available via the API: GET
        /workspaces/{selectedId}/billing/history
      </p>
      <p>
        <Link href="/app/billing/plans">Back to plans</Link>
      </p>
    </>
  );
}

export default function StatusPage() {
  return (
    <Suspense fallback={<p>Loading status…</p>}>
      <StatusContent />
    </Suspense>
  );
}
