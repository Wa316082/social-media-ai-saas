"use client";

import { Suspense, useEffect, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import Link from "next/link";
import {
  ApiError,
  apiGet,
  apiPost,
  formatMoney,
  type CheckoutResponse,
  type Plan,
  type PlansResponse,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import { useToast } from "@/lib/toast";
import { useWorkspaces, WorkspacePicker } from "@/lib/useWorkspaces";
import CreateWorkspaceForm from "@/components/CreateWorkspaceForm";

function CheckoutContent() {
  const user = useRequireLogin();
  const router = useRouter();
  const { toast } = useToast();
  const searchParams = useSearchParams();
  const planPriceIdParam = searchParams.get("plan_price_id");
  const planPriceId = planPriceIdParam ? Number(planPriceIdParam) : NaN;

  const {
    workspaces,
    selectedId,
    setSelectedId,
    selected,
    loading: wsLoading,
    error: wsError,
  } = useWorkspaces();

  const [planName, setPlanName] = useState<string | null>(null);
  const [priceLabel, setPriceLabel] = useState<string | null>(null);
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [address, setAddress] = useState("");
  const [city, setCity] = useState("");
  const [postcode, setPostcode] = useState("");
  const [country, setCountry] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<string[]>([]);
  const [busy, setBusy] = useState(false);
  const [redirecting, setRedirecting] = useState<string | null>(null);
  // Dev-only test payment (Module 8). Set only when the server's checkout
  // response says test_mode: true — the browser never decides this itself.
  const [testCheckout, setTestCheckout] = useState<{
    transaction_id: string;
    test_pay_url: string;
  } | null>(null);
  const [testPaying, setTestPaying] = useState(false);

  // Show the selected price so the customer can confirm what they pay.
  useEffect(() => {
    if (!user || !Number.isInteger(planPriceId)) return;
    let cancelled = false;
    apiGet<PlansResponse>("/billing/plans")
      .then((res) => {
        if (cancelled) return;
        for (const plan of res.plans as Plan[]) {
          const price = plan.prices.find((p) => p.id === planPriceId);
          if (price) {
            setPlanName(plan.name);
            setPriceLabel(
              `${formatMoney(price.amount_minor, price.currency)} / ${price.billing_interval}`,
            );
            return;
          }
        }
      })
      .catch(() => {
        // A 401 is handled centrally (session-expired toast + redirect).
        // Price lookup is a nicety — checkout still works without it.
      });
    return () => {
      cancelled = true;
    };
  }, [user, planPriceId]);

  async function onSubmit(e: React.FormEvent) {
    e.preventDefault();
    if (!selectedId) return;
    setError(null);
    setFieldErrors([]);
    setBusy(true);
    try {
      const res = await apiPost<CheckoutResponse>(
        `/workspaces/${selectedId}/billing/sslcommerz/checkout`,
        {
          plan_price_id: planPriceId,
          name,
          email,
          phone,
          address,
          city,
          postcode,
          country,
        },
      );
      if (res.test_mode && res.test_pay_url) {
        // Test mode: no gateway page exists. Show the test-payment card
        // instead of redirecting; the customer confirms the fake payment
        // below and the API runs the real fulfillment chain.
        setTestCheckout({
          transaction_id: res.transaction_id,
          test_pay_url: res.test_pay_url,
        });
        return;
      }
      if (!res.checkout_url) {
        setError("Checkout started but no payment page was returned.");
        toast("error", "Checkout started but no payment page was returned.");
        return;
      }
      setRedirecting(res.transaction_id);
      window.location.href = res.checkout_url;
    } catch (err) {
      if (err instanceof ApiError) {
        // A 401 is handled centrally (session-expired toast + redirect).
        if (err.status === 401) return;
        setError(err.message);
        setFieldErrors(err.fieldErrorLines());
        toast("error", err.message);
      } else {
        const message =
          err instanceof Error ? err.message : "Checkout failed.";
        setError(message);
        toast("error", message);
      }
    } finally {
      setBusy(false);
    }
  }

  // Dev-only test payment (Module 8): completes the checkout through the
  // API's real fulfillment chain — no gateway, no real money. The status
  // page then polls the real subscription + payments APIs, unchanged.
  async function payTest() {
    if (!testCheckout || !selectedId) return;
    setError(null);
    setTestPaying(true);
    try {
      await apiPost(testCheckout.test_pay_url, {
        transaction_id: testCheckout.transaction_id,
      });
      toast("success", "Test payment confirmed — no real money was charged.");
      router.push(
        `/app/billing/status?tran_id=${encodeURIComponent(testCheckout.transaction_id)}&result=success`,
      );
    } catch (err) {
      if (err instanceof ApiError) {
        // A 401 is handled centrally (session-expired toast + redirect).
        if (err.status === 401) return;
        setError(err.message);
        toast("error", err.message);
      } else {
        const message =
          err instanceof Error ? err.message : "Test payment failed.";
        setError(message);
        toast("error", message);
      }
    } finally {
      setTestPaying(false);
    }
  }

  if (!user) return <p className="py-8 text-center text-sm font-bold text-plum-mid">Checking your login…</p>;
  if (wsLoading) return <p className="py-8 text-center text-sm font-bold text-plum-mid">Loading…</p>;
  if (wsError) return <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">{wsError}</p>;

  if (!planPriceIdParam || !Number.isInteger(planPriceId)) {
    return (
      <div className="space-y-4">
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">Checkout</h1>
        <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">No plan price was selected.</p>
        <p className="text-sm font-medium text-plum-mid">
          <Link href="/app/billing/plans" className="font-bold text-purple underline">Choose a plan first</Link>.
        </p>
      </div>
    );
  }

  if (workspaces.length === 0) {
    return (
      <div className="space-y-6">
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">Checkout</h1>
        <p className="text-sm font-bold text-plum-mid">
          Checkout needs a workspace to bill — create one below, then come
          back to choose a plan.
        </p>
        <CreateWorkspaceForm />
        <p className="text-sm font-medium text-plum-mid">
          <Link href="/app/billing/plans" className="font-bold text-purple underline">Back to plans</Link>
        </p>
      </div>
    );
  }

  // Dev-only test payment (Module 8): the checkout was created by the
  // server in test mode, so there is no gateway page. The customer
  // confirms the fake payment here; the API then runs the real
  // fulfillment chain and the status page shows the live result.
  if (testCheckout) {
    return (
      <section className="mx-auto max-w-3xl">
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">Checkout</h1>
        <div className="mt-6 space-y-5 rounded-[24px] border-2 border-dashed border-amber-400 bg-amber-50 p-7 shadow-sm">
          <p className="inline-flex items-center rounded-full bg-amber-400 px-3 py-1 text-xs font-extrabold tracking-wide text-plum-dark">
            TEST MODE
          </p>
          <h2 className="text-2xl font-extrabold tracking-tight text-plum-dark">
            Test payment — no real money will be charged
          </h2>
          <p className="text-sm font-medium text-plum-mid">
            This project is still being built, so payments are simulated.
            Paying below activates your subscription through the same
            server-side fulfillment as a real payment — nothing is charged
            to any card or account.
          </p>
          {planName && (
            <p className="text-sm font-bold text-plum-dark">
              {planName}
              {priceLabel ? ` — ${priceLabel}` : ""}
            </p>
          )}
          <p className="text-sm font-medium text-plum-mid">
            Transaction {testCheckout.transaction_id}
            {selected ? ` · Workspace: ${selected.name}` : ""}
          </p>
          {error && (
            <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700" role="alert">
              {error}
            </p>
          )}
          <button
            type="button"
            onClick={() => void payTest()}
            disabled={testPaying}
            className="inline-flex min-h-11 w-full items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50"
          >
            {testPaying ? "Confirming test payment…" : "Pay (test)"}
          </button>
          <p className="text-sm font-medium text-plum-mid">
            <Link href="/app/billing/plans" className="font-bold text-purple underline">Back to plans</Link>
          </p>
        </div>
      </section>
    );
  }

  return (
    <section className="mx-auto max-w-3xl">
      <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">Checkout</h1>
      {planName && (
        <p>
          {planName}
          {priceLabel ? ` — ${priceLabel}` : ""} (price #{planPriceId})
        </p>
      )}
      {redirecting && (
        <p className="rounded-2xl bg-mint/70 px-4 py-3 text-sm font-bold text-plum-dark">
          Checkout started (transaction {redirecting}). Redirecting you to the
          SSLCOMMERZ payment page…
        </p>
      )}
      <form onSubmit={onSubmit} className="mt-6 space-y-5 rounded-[24px] bg-white p-7 shadow-sm [&_input]:mt-1.5 [&_input]:w-full [&_input]:rounded-2xl [&_input]:border [&_input]:border-purple/30 [&_input]:bg-white [&_input]:px-4 [&_input]:py-3 [&_input]:text-sm [&_input]:font-medium [&_input]:text-plum [&_input]:outline-none [&_input]:focus:border-purple [&_input]:focus:ring-2 [&_input]:focus:ring-lavender">
        <WorkspacePicker
          workspaces={workspaces}
          selectedId={selectedId}
          onChange={setSelectedId}
        />
        {selected && <p className="text-sm font-medium text-plum-mid">Paying for workspace: {selected.name}</p>}
        {error && (
          <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700" role="alert">
            {error}
          </p>
        )}
        {fieldErrors.length > 0 && (
          <ul className="list-disc space-y-1 rounded-2xl bg-red-50 px-4 py-3 pl-8 text-sm font-medium text-red-700">
            {fieldErrors.map((line) => (
              <li key={line}>{line}</li>
            ))}
          </ul>
        )}
        <label className="block text-sm font-bold text-plum-dark">
          <span>Name</span>
          <input
            required
            maxLength={50}
            autoComplete="name"
            value={name}
            onChange={(e) => setName(e.target.value)}
          />
        </label>
        <label className="block text-sm font-bold text-plum-dark">
          <span>Email</span>
          <input
            type="email"
            required
            maxLength={50}
            autoComplete="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
          />
        </label>
        <label className="block text-sm font-bold text-plum-dark">
          <span>Phone</span>
          <input
            type="tel"
            required
            maxLength={20}
            autoComplete="tel"
            value={phone}
            onChange={(e) => setPhone(e.target.value)}
          />
        </label>
        <label className="block text-sm font-bold text-plum-dark">
          <span>Address</span>
          <input
            required
            maxLength={50}
            autoComplete="street-address"
            value={address}
            onChange={(e) => setAddress(e.target.value)}
          />
        </label>
        <label className="block text-sm font-bold text-plum-dark">
          <span>City</span>
          <input
            required
            maxLength={50}
            autoComplete="address-level2"
            value={city}
            onChange={(e) => setCity(e.target.value)}
          />
        </label>
        <label className="block text-sm font-bold text-plum-dark">
          <span>Postcode</span>
          <input
            required
            maxLength={30}
            autoComplete="postal-code"
            value={postcode}
            onChange={(e) => setPostcode(e.target.value)}
          />
        </label>
        <label className="block text-sm font-bold text-plum-dark">
          <span>Country</span>
          <input
            required
            maxLength={50}
            autoComplete="country-name"
            value={country}
            onChange={(e) => setCountry(e.target.value)}
          />
        </label>
        <button type="submit" className="inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50 w-full" disabled={busy || !!redirecting}>
          {busy ? "Starting checkout…" : "Pay with SSLCOMMERZ"}
        </button>
      </form>
      <p className="text-sm font-medium text-plum-mid">
        You will be taken to the SSLCOMMERZ hosted payment page. Your
        subscription is only activated after the API verifies the payment
        server-side.
      </p>
    </section>
  );
}

export default function CheckoutPage() {
  return (
    <Suspense fallback={<p>Loading checkout…</p>}>
      <CheckoutContent />
    </Suspense>
  );
}
