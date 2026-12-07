/**
 * Client-side API helper for the Socirova Laravel API (Module 6).
 *
 * All calls go to the SAME-ORIGIN Next.js proxy Route Handler
 * (`/api/v1/...` → `app/api/[...path]/route.ts`), which reads the
 * Sanctum token from the httpOnly `socirova_session` cookie and forwards
 * the request to Laravel with an Authorization header. The browser
 * token — there is no token in any JS-readable store, and this file
 * sends no Authorization header itself.
 *
 * Auth (login / register / logout) goes through dedicated Route Handlers
 * (`/api/auth/*`, see `authRequest`) — the login handler sets the cookie,
 * the logout handler clears it.
 *
 * The API is inconsistent about envelopes:
 * - Auth and workspaces use the ApiResponse envelope
 *   { success, message, data, errors }.
 * - Billing endpoints return raw JSON, e.g. { plans: [...] } or
 *   { data: {...} | null, trial_available: true }.
 * apiGet / apiPost unwrap the envelope when one is present and otherwise
 * return the raw JSON body, so callers always get the payload.
 */

/** API amounts are minor units (e.g. 4900 = BDT 49.00). Format as major units. */
export function formatMoney(amountMinor: number, currency: string): string {
  return `${currency} ${(amountMinor / 100).toFixed(2)}`;
}

export interface ApiErrorOptions {
  status: number;
  message: string;
  errors?: Record<string, string[]>;
}

/** Error thrown by apiGet/apiPost/authRequest. `message` is the API's own message. */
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

function errorFromBody(
  status: number,
  body: unknown,
): ApiError {
  const message =
    (isEnvelope(body) && body.message) ||
    (typeof body === "object" && body !== null && "message" in body
      ? String((body as { message: unknown }).message)
      : null) ||
    `Request failed (${status})`;
  const errors =
    (isEnvelope(body) && body.errors) ||
    (typeof body === "object" && body !== null && "errors" in body
      ? ((body as { errors: unknown }).errors as Record<string, string[]>)
      : undefined);
  return new ApiError({ status, message, errors });
}

async function readBody(res: Response): Promise<unknown> {
  const text = await res.text();
  if (!text) return null;
  try {
    return JSON.parse(text) as unknown;
  } catch {
    return null;
  }
}

/**
 * Called whenever a proxied API call gets a 401. Registered by
 * AuthProvider: it clears the signed-in user, toasts "session expired",
 * drops the stale cookie, and leaves protected pages for /login.
 * Login/register failures do NOT go through here (they use authRequest).
 */
let unauthorizedHandler: (() => void) | null = null;

export function setUnauthorizedHandler(handler: (() => void) | null): void {
  unauthorizedHandler = handler;
}

async function request<T>(path: string, init: RequestInit): Promise<T> {
  const res = await fetch(`/api/v1${path}`, {
    ...init,
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
      ...(init.headers ?? {}),
    },
  });

  const body = await readBody(res);

  if (!res.ok) {
    if (res.status === 401) unauthorizedHandler?.();
    throw errorFromBody(res.status, body);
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

export function apiPut<T>(path: string, body: unknown): Promise<T> {
  return request<T>(path, { method: "PUT", body: JSON.stringify(body) });
}

export function apiPatch<T>(path: string, body: unknown): Promise<T> {
  return request<T>(path, { method: "PATCH", body: JSON.stringify(body) });
}

export function apiDelete<T>(path: string): Promise<T> {
  return request<T>(path, { method: "DELETE" });
}

/**
 * POST a multipart/form-data upload (Module 10: content media).
 * Unlike request(), this must NOT set a Content-Type header — the
 * browser sets `multipart/form-data; boundary=...` itself — and it
 * must NOT JSON-encode the body. The proxy forwards the raw body to
 * Laravel unchanged (see app/api/[...path]/route.ts).
 */
export async function apiUpload<T>(path: string, file: File): Promise<T> {
  const form = new FormData();
  form.append("file", file);

  const res = await fetch(`/api/v1${path}`, {
    method: "POST",
    credentials: "same-origin",
    headers: { Accept: "application/json" },
    body: form,
  });

  const body = await readBody(res);

  if (!res.ok) {
    if (res.status === 401) unauthorizedHandler?.();
    throw errorFromBody(res.status, body);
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

/**
 * POST to a Next.js auth Route Handler (`/api/auth/*`). Used for login,
 * register, and logout — the handlers set/clear the httpOnly session
 * cookie. Returns the handler's JSON body as-is (no envelope unwrapping:
 * login returns `{ user }`, logout returns `{ success, revoked }`).
 * A 401 here is a login failure, not a dead session, so it never fires
 * the unauthorized handler.
 */
export async function authRequest<T>(path: string, body: unknown): Promise<T> {
  const res = await fetch(`/api/auth${path}`, {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
    },
    body: JSON.stringify(body),
  });

  const parsed = await readBody(res);

  if (!res.ok) {
    throw errorFromBody(res.status, parsed);
  }

  return parsed as T;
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

/**
 * What the login Route Handler returns to the browser: the user only.
 * The token stays server-side, inside the httpOnly cookie.
 */
export interface LoginResponse {
  user: AuthUser;
}

export interface LogoutResponse {
  success: boolean;
  /** True when Laravel confirmed the token was revoked. */
  revoked: boolean;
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
  /** True when the payment was completed in dev-only test mode (Module 8). */
  is_test: boolean;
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
  /** Null in test mode (Module 8): there is no gateway page to go to. */
  checkout_url: string | null;
  status: string;
  /**
   * Set by the server only. The browser never decides test mode itself:
   * when true, the checkout page must offer the test-pay card instead of
   * redirecting to a gateway.
   */
  test_mode?: boolean;
  /** Present only when test_mode is true; POST { transaction_id } here. */
  test_pay_url?: string | null;
}

/* ------------------------------------------------------------------ */
/* Social accounts (Module 9, docs Phase 7.1) — mirror the API        */
/* contract exactly. Disconnected rows are excluded from the list, so  */
/* an account here is always connected | expired | error.              */
/* ------------------------------------------------------------------ */

/** Status of one connected social account, as the API returns it. */
export type SocialAccountStatus = "connected" | "expired" | "error";

export interface SocialAccount {
  id: number;
  provider: string;
  provider_account_id: string;
  name: string;
  username: string | null;
  avatar_url: string | null;
  status: SocialAccountStatus;
  scopes: string[];
  expires_at: string | null;
  /** True when the account was connected via the dev-only test provider. */
  is_test: boolean;
  connected_at: string | null;
  last_error: string | null;
}

export interface SocialProviderEntry {
  provider: string;
  label: string;
  /** False until the app credentials for this provider are configured. */
  configured: boolean;
  accounts: SocialAccount[];
}

export interface SocialAccountsLimit {
  /** False when the workspace has no subscription access right now. */
  allowed: boolean;
  /** Null = unlimited. */
  limit: number | null;
  connected_count: number;
}

export interface SocialAccountsResponse {
  /** The 7 docs §16.1 providers in order, plus "test" only when enabled. */
  providers: SocialProviderEntry[];
  limit: SocialAccountsLimit;
}

/**
 * POST .../social-accounts/{provider}/connect. Real providers answer
 * with an authorization_url to redirect the browser to; the test
 * provider answers with connected=true and the account (no redirect).
 */
export interface ConnectResponse {
  provider: string;
  authorization_url?: string | null;
  connected?: boolean;
  account?: SocialAccount;
}

export interface DisconnectResponse {
  status: string; // "disconnected"
}

export interface RefreshResponse {
  account: SocialAccount;
}

/** GET .../social-accounts/{accountId}/health. */
export interface SocialAccountHealth {
  health: "healthy" | "expiring" | "expired" | "error";
  status: string;
  expires_at: string | null;
  last_error: string | null;
}

/** One Facebook Page offered by the page picker. */
export interface PagePickerPage {
  id: string;
  name: string;
  category: string;
  instagram_business_account_id: string | null;
}

export interface FacebookPagesResponse {
  pages: PagePickerPage[];
}

export interface FinalizeResponse {
  account: SocialAccount;
}

/* ------------------------------------------------------------------ */
/* Content posts + AI (Module 10, docs 6.1/6.2/7.2) — mirror the API   */
/* contract exactly. A post is created via POST .../content/posts and  */
/* then published (publish-now) or scheduled; targets carry the        */
/* per-network outcome, including the live provider_post_url.          */
/* ------------------------------------------------------------------ */

export type PostStatus =
  | "draft"
  | "scheduled"
  | "queued"
  | "publishing"
  | "published"
  | "failed"
  | "partial";

export type PostTargetStatus =
  | "pending"
  | "queued"
  | "publishing"
  | "published"
  | "failed";

export interface PostMedia {
  path: string;
  kind: "image" | "video";
  url: string;
}

export interface PostTarget {
  id: number;
  social_account_id: number;
  provider: string;
  account_name: string;
  status: PostTargetStatus;
  provider_post_id: string | null;
  provider_post_url: string | null;
  error: string | null;
  published_at: string | null;
}

export interface Post {
  id: number;
  workspace_id: string | number;
  text: string | null;
  status: PostStatus;
  scheduled_at: string | null;
  published_at: string | null;
  media: PostMedia[];
  ai_generation_id: number | null;
  campaign_id: number | null;
  approved_at: string | null;
  error: string | null;
  targets: PostTarget[];
  created_at: string;
  updated_at: string;
}

/** POST .../content/posts. `media` holds stored paths from the media endpoint. */
export interface CreatePostInput {
  text?: string | null;
  media?: string[];
  social_account_ids: string[];
  scheduled_at?: string | null;
}

/** GET .../content/posts — the API paginates 15 posts per page. */
export interface PostsResponse {
  posts: {
    data: Post[];
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
  };
}

/**
 * POST .../content/media — one file per call. Images: jpeg/png/webp/gif,
 * max 10 MB. Video: mp4/mov/webm, max 250 MB. A post carries up to 10
 * images OR one video, never both — the API 422s mixed media.
 */
export interface MediaUpload {
  path: string;
  kind: "image" | "video";
  url: string;
  filename: string;
}

/** POST .../ai/generate-text. `provider: "stub"` is the dev-only test mode. */
export interface AiGeneration {
  text: string;
  generation_id: number | string;
  provider: "stub" | "openai";
  is_test: boolean;
  model: string | null;
}

export type AiTone = "friendly" | "professional" | "playful";
export type AiLength = "short" | "medium";

/* ------------------------------------------------------------------ */
/* Business profile (Module 11 slice 1) — the brand voice the API     */
/* prepends to every AI generation prompt for the workspace. All four  */
/* fields are optional; GET answers null fields when no profile        */
/* exists yet.                                                         */
/* ------------------------------------------------------------------ */

export interface BusinessProfile {
  business_name: string | null;
  description: string | null;
  tone: string | null;
  target_audience: string | null;
  updated_at: string | null;
}

/** PUT .../business-profile. Empty strings are stored as null. */
export interface BusinessProfileInput {
  business_name?: string | null;
  description?: string | null;
  tone?: string | null;
  target_audience?: string | null;
}

/* ------------------------------------------------------------------ */
/* Campaigns (Module 11 Phase 1 + Phase 2 auto-scheduling) — a        */
/* subject + an optional number of posts (1–50, or null = unlimited  */
/* until stopped) generated on a schedule: one fresh post every       */
/* interval_hours (1–24, default 2), published automatically with no  */
/* manual approval while the campaign is active. The manual flow      */
/* (generate → approve by hand → publish) still works on drafts.      */
/* ------------------------------------------------------------------ */

export type CampaignStatus =
  | "draft"
  | "generating"
  | "awaiting_approval"
  | "ready"
  | "active"
  | "completed"
  | "stopped";

export interface Campaign {
  id: number;
  subject: string;
  /** Null = unlimited: keep posting until the campaign is stopped. */
  total_posts: number | null;
  /** Hours between auto-published posts, 1–24 (default 2). */
  interval_hours: number;
  /** Set only while active: when the next post is due. */
  next_run_at: string | null;
  status: CampaignStatus;
  last_error: string | null;
  social_account_ids: number[];
  generated_count: number;
  approved_count: number;
  published_count: number;
  created_at: string;
}

/**
 * POST .../campaigns. `total_posts` is optional — blank/null means
 * unlimited until stopped. `interval_hours` is optional, 1–24,
 * default 2.
 */
export interface CreateCampaignInput {
  subject: string;
  total_posts?: number | null;
  interval_hours?: number;
  social_account_ids: number[];
}

/** GET .../campaigns — the API paginates 15 campaigns per page. */
export interface CampaignsResponse {
  campaigns: {
    data: Campaign[];
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
  };
}

/** GET .../campaigns/{id} — the campaign plus its generated posts. */
export interface CampaignDetailResponse {
  campaign: Campaign;
  posts: Post[];
}
