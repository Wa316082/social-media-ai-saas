"use client";

import { Suspense, useEffect, useState } from "react";
import { useSearchParams } from "next/navigation";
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
