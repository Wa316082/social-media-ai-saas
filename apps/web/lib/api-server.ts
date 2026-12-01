/**
 * Server-only session + API helpers (Module 6).
 *
 * Imported ONLY by Next.js Route Handlers, which run on the server.
 * Never import this file from a client component — the Sanctum token
 * must never reach browser JavaScript.
 */

/** Name of the httpOnly session cookie that carries the Sanctum token. */
export const SESSION_COOKIE = "socirova_session";

/**
 * Session lifetime: 7 days. Chosen so a customer is not signed out
 * mid-week, while a stolen cookie still stops working after a week.
 * Sanctum tokens themselves do not expire server-side, so this cookie
 * Max-Age is what bounds the session; signing out deletes the token
 * server-side immediately (see POST /api/v1/auth/logout).
 */
export const SESSION_MAX_AGE_SECONDS = 60 * 60 * 24 * 7;

/** Base URL of the Laravel API (server-side; same value as the public env). */
export const API_BASE_URL = (
  process.env.NEXT_PUBLIC_API_URL ?? "http://127.0.0.1:8000/api/v1"
).replace(/\/$/, "");

/** Cookie flags for the session cookie. */
export function sessionCookieOptions() {
  return {
    httpOnly: true,
    // Lax: the cookie is sent on top-level navigations (e.g. back from the
    // SSLCOMMERZ return page) but not on cross-site sub-requests.
    sameSite: "lax" as const,
    path: "/",
    // Secure only in production: local dev runs over plain http://localhost.
    secure: process.env.NODE_ENV === "production",
    maxAge: SESSION_MAX_AGE_SECONDS,
  };
}

/** Same flags, but expiring the cookie immediately (used on logout). */
export function clearSessionCookieOptions() {
  return { ...sessionCookieOptions(), maxAge: 0 };
}
