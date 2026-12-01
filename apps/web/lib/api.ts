/**
 * Client-side API helper for the Socirova Laravel API.
 *
 * All calls are made from the browser with the Sanctum token stored in
 * localStorage (see lib/auth.tsx). There is no server session in this
 * phase, so nothing here runs in a server component.
 *
 * The API is inconsistent about envelopes:
 * - Auth and workspaces use the ApiResponse envelope
 *   { success, message, data, errors }.
 * - Billing endpoints return raw JSON, e.g. { plans: [...] } or
 *   { data: {...} | null, trial_available: true }.
 * apiGet / apiPost unwrap the envelope when one is present and otherwise
 * return the raw JSON body, so callers always get the payload.
 */

export const API_BASE_URL = (
  process.env.NEXT_PUBLIC_API_URL ?? "http://127.0.0.1:8000/api/v1"
).replace(/\/$/, "");

export const TOKEN_KEY = "socirova_token";

export function getStoredToken(): string | null {
  if (typeof window === "undefined") return null;
  return window.localStorage.getItem(TOKEN_KEY);
}

/** API amounts are minor units (e.g. 4900 = BDT 49.00). Format as major units. */
export function formatMoney(amountMinor: number, currency: string): string {
  return `${currency} ${(amountMinor / 100).toFixed(2)}`;
}

export interface ApiErrorOptions {
  status: number;
  message: string;
  errors?: Record<string, string[]>;
}

/** Error thrown by apiGet/apiPost. `message` is the API's own message. */
export class ApiError extends Error {
  status: number;
  errors?: Record<string, string[]>;

  constructor({ status, message, errors }: ApiErrorOptions) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.errors = errors;
  }

  /** Flatten Laravel-style field errors into "field: message" lines. */
  fieldErrorLines(): string[] {
    if (!this.errors) return [];
    return Object.entries(this.errors).flatMap(([field, messages]) =>
      messages.map((m) => `${field}: ${m}`),
    );
  }
}

function isEnvelope(body: unknown): body is {
  success: boolean;
  message?: string;
  data: unknown;
  errors?: Record<string, string[]> | null;
} {
  return (
    typeof body === "object" &&
    body !== null &&
    "success" in body &&
    "data" in body
  );
}

async function request<T>(path: string, init: RequestInit): Promise<T> {
  const token = getStoredToken();
  const res = await fetch(`${API_BASE_URL}${path}`, {
    ...init,
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(init.headers ?? {}),
    },
  });

  let body: unknown = null;
  const text = await res.text();
  if (text) {
    try {
      body = JSON.parse(text) as unknown;
    } catch {
      body = null;
    }
  }

  if (!res.ok) {
    const message =
      (isEnvelope(body) && body.message) ||
      (typeof body === "object" && body !== null && "message" in body
        ? String((body as { message: unknown }).message)
        : null) ||
      `Request failed (${res.status})`;
    const errors =
      (isEnvelope(body) && body.errors) ||
      (typeof body === "object" && body !== null && "errors" in body
        ? ((body as { errors: unknown }).errors as Record<string, string[]>)
        : undefined);
    throw new ApiError({ status: res.status, message, errors });
  }

  if (isEnvelope(body)) {
    if (body.success === false) {
      throw new ApiError({
        status: res.status,
        message: body.message ?? "Request failed",
        errors: body.errors ?? undefined,
      });
    }
    return body.data as T;
  }

  return body as T;
}

export function apiGet<T>(path: string): Promise<T> {
  return request<T>(path, { method: "GET" });
}

export function apiPost<T>(path: string, body: unknown): Promise<T> {
  return request<T>(path, { method: "POST", body: JSON.stringify(body) });
}

/* ------------------------------------------------------------------ */
/* Types (mirror the API responses — nothing is hard-coded here)       */
/* ------------------------------------------------------------------ */

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  email_verified_at: string | null;
}

export interface LoginResponse {
  token: string;
  token_type: string;
  user: AuthUser;
}

export interface Workspace {
  id: string; // public_id
  name: string;
  slug: string;
  timezone: string;
  status: string;
}

export interface PlanPrice {
  id: number; // integer plan_price_id
  code: string;
  currency: string;
  billing_interval: string;
  amount_minor: number;
  purchasable: boolean;
}

export interface Entitlement {
  feature_key: string;
  is_enabled: boolean;
  limit_value: number | null;
}

export interface Plan {
  id: string; // plan public_id
  code: string;
  name: string;
  description: string | null;
  trial_days: number;
  sort_order: number;
  prices: PlanPrice[];
  entitlements: Entitlement[];
}

export interface PlansResponse {
  plans: Plan[];
}

export interface Subscription {
  reference: string;
  status: string;
  source: string;
  plan: { id: string; code: string; name: string } | null;
  price: {
    id: number;
    currency: string;
    amount_minor: number;
    billing_interval: string;
  };
  started_at: string | null;
  trial_ends_at: string | null;
  current_period_starts_at: string | null;
  current_period_ends_at: string | null;
  cancel_at_period_end: boolean;
  canceled_at: string | null;
  ended_at: string | null;
  entitlements: Entitlement[];
  trial_available: boolean;
}

export interface SubscriptionResponse {
  data: Subscription | null;
  trial_available: boolean;
}

export interface Payment {
  transaction_id: string;
  status: string;
  plan_name: string | null;
  currency: string;
  amount_minor: number;
  risk_level: number;
  verified_at: string | null;
  fulfillment_status: string;
  created_at: string | null;
}

export interface PaymentsResponse {
  payments: {
    data: Payment[];
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
  };
}

export interface CheckoutResponse {
  transaction_id: string;
  checkout_url: string;
  status: string;
}
