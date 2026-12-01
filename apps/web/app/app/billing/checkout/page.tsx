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
import { clearToken, useRequireLogin } from "@/lib/auth";
import { useWorkspaces, WorkspacePicker } from "@/lib/useWorkspaces";

function CheckoutContent() {
  const token = useRequireLogin();
  const router = useRouter();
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
  } = useWorkspaces(token);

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
    if (!token || !Number.isInteger(planPriceId)) return;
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
      .catch((err: unknown) => {
        if (!cancelled && err instanceof ApiError && err.status === 401) {
          clearToken();
          router.replace("/login");
        }
        // Price lookup is a nicety — checkout still works without it.
      });
    return () => {
      cancelled = true;
    };
  }, [token, planPriceId, router]);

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
        if (err.status === 401) {
          clearToken();
          router.replace("/login");
          return;
        }
        setError(err.message);
        setFieldErrors(err.fieldErrorLines());
      } else {
        setError(err instanceof Error ? err.message : "Checkout failed.");
      }
    } finally {
      setBusy(false);
    }
  }

  if (!token) return <p>Checking your login…</p>;
  if (wsLoading) return <p>Loading…</p>;
  if (wsError) return <p className="error">{wsError}</p>;

  if (!planPriceIdParam || !Number.isInteger(planPriceId)) {
    return (
      <>
        <h1>Checkout</h1>
        <p className="error">No plan price was selected.</p>
        <p>
          <Link href="/app/billing/plans">Choose a plan first</Link>.
        </p>
      </>
    );
  }

  if (workspaces.length === 0) {
    return (
      <>
        <h1>Checkout</h1>
        <p className="error">
          No workspace found — create one in the admin panel first.
        </p>
        <p>
          <Link href="/app/billing/plans">Back to plans</Link>
        </p>
      </>
    );
  }

  return (
    <>
      <h1>Checkout</h1>
      {planName && (
        <p>
          {planName}
          {priceLabel ? ` — ${priceLabel}` : ""} (price #{planPriceId})
        </p>
      )}
      {redirecting && (
        <p className="success">
          Checkout started (transaction {redirecting}). Redirecting you to the
          SSLCOMMERZ payment page…
        </p>
      )}
      <form onSubmit={onSubmit} className="card">
        <WorkspacePicker
          workspaces={workspaces}
          selectedId={selectedId}
          onChange={setSelectedId}
        />
        {selected && <p className="muted">Paying for workspace: {selected.name}</p>}
        {error && (
          <p className="error" role="alert">
            {error}
          </p>
        )}
        {fieldErrors.length > 0 && (
          <ul className="error">
            {fieldErrors.map((line) => (
              <li key={line}>{line}</li>
            ))}
          </ul>
        )}
        <label className="field">
          <span>Name</span>
          <input
            required
            maxLength={50}
            autoComplete="name"
            value={name}
            onChange={(e) => setName(e.target.value)}
          />
        </label>
        <label className="field">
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
        <label className="field">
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
        <label className="field">
          <span>Address</span>
          <input
            required
            maxLength={50}
            autoComplete="street-address"
            value={address}
            onChange={(e) => setAddress(e.target.value)}
          />
        </label>
        <label className="field">
          <span>City</span>
          <input
            required
            maxLength={50}
            autoComplete="address-level2"
            value={city}
            onChange={(e) => setCity(e.target.value)}
          />
        </label>
        <label className="field">
          <span>Postcode</span>
          <input
            required
            maxLength={30}
            autoComplete="postal-code"
            value={postcode}
            onChange={(e) => setPostcode(e.target.value)}
          />
        </label>
        <label className="field">
          <span>Country</span>
          <input
            required
            maxLength={50}
            autoComplete="country-name"
            value={country}
            onChange={(e) => setCountry(e.target.value)}
          />
        </label>
        <button type="submit" className="button" disabled={busy || !!redirecting}>
          {busy ? "Starting checkout…" : "Pay with SSLCOMMERZ"}
        </button>
      </form>
      <p className="muted">
        You will be taken to the SSLCOMMERZ hosted payment page. Your
        subscription is only activated after the API verifies the payment
        server-side.
      </p>
    </>
  );
}

export default function CheckoutPage() {
  return (
    <Suspense fallback={<p>Loading checkout…</p>}>
      <CheckoutContent />
    </Suspense>
  );
}
