import { NextRequest, NextResponse } from "next/server";

/**
 * Route protection (Module 6).
 *
 * Honest limit: middleware can only check that the `socirova_session`
 * cookie EXISTS, not that the token inside it is still valid. A stolen
 * or revoked token still passes this gate — real validity is enforced by
 * Laravel on every API call (a 401 clears the session and sends the user
 * to /login, see lib/auth.tsx).
 *
 * - /app/* without a cookie → /login?next=<original path>
 * - /app with a cookie → /app/dashboard (the landing page)
 * - /login or /register WITH a cookie → /app/dashboard
 * - Public pages, /robots.txt, /sitemap.xml and static assets are
 *   untouched (they are outside the matcher below).
 */
const SESSION_COOKIE = "socirova_session";

export function middleware(request: NextRequest) {
  const hasSession = request.cookies.has(SESSION_COOKIE);
  const { pathname } = request.nextUrl;

  if (pathname === "/app" && hasSession) {
    return NextResponse.redirect(new URL("/app/dashboard", request.url));
  }

  if (pathname.startsWith("/app") && !hasSession) {
    const url = request.nextUrl.clone();
    url.pathname = "/login";
    url.searchParams.set("next", pathname + request.nextUrl.search);
    return NextResponse.redirect(url);
  }

  if ((pathname === "/login" || pathname === "/register") && hasSession) {
    return NextResponse.redirect(new URL("/app/dashboard", request.url));
  }

  return NextResponse.next();
}

export const config = {
  matcher: ["/app", "/app/:path*", "/login", "/register"],
};
