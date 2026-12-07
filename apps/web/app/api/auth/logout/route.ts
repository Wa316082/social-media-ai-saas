import { isSafeWriteOrigin } from "@/lib/same-origin";
import { NextRequest, NextResponse } from "next/server";
import {
  API_BASE_URL,
  SESSION_COOKIE,
  clearSessionCookieOptions,
} from "@/lib/api-server";

/**
 * POST /api/auth/logout — signs out server-side AND locally.
 *
 * Calls Laravel POST /api/v1/auth/logout with the cookie's token so the
 * token is revoked there. The cookie is cleared REGARDLESS of whether
 * that call succeeds (Laravel down, token already dead, …) — the local
 * session is gone either way. The response says whether the server-side
 * revocation was confirmed (`revoked`), so the UI can say so honestly.
 */
export async function POST(request: NextRequest) {
  if (!isSafeWriteOrigin(request)) {
    return NextResponse.json({ message: "Forbidden origin." }, { status: 403 });
  }

  const token = request.cookies.get(SESSION_COOKIE)?.value;
  let revoked = false;

  if (token) {
    try {
      const res = await fetch(`${API_BASE_URL}/auth/logout`, {
        method: "POST",
        headers: {
          Accept: "application/json",
          Authorization: `Bearer ${token}`,
        },
      });
      revoked = res.ok;
    } catch {
      revoked = false;
    }
  }

  const response = NextResponse.json({ success: true, revoked });
  response.cookies.set(SESSION_COOKIE, "", clearSessionCookieOptions());
  return response;
}
