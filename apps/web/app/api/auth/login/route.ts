import { isSafeWriteOrigin } from "@/lib/same-origin";
import { NextRequest, NextResponse } from "next/server";
import {
  API_BASE_URL,
  SESSION_COOKIE,
  sessionCookieOptions,
} from "@/lib/api-server";

/**
 * POST /api/auth/login — the browser's only way to sign in.
 *
 * The credentials are forwarded to Laravel server-side. On success the
 * Sanctum token is stored ONLY in the httpOnly `socirova_session`
 * cookie, and the response body carries just the user — the token is
 * never returned to browser JavaScript. On failure the Laravel status
 * and message are passed through, with no cookie set.
 */
interface LoginApiResponse {
  data?: { token?: unknown; user?: unknown };
  message?: unknown;
}

export async function POST(request: NextRequest) {
  if (!isSafeWriteOrigin(request)) {
    return NextResponse.json({ message: "Forbidden origin." }, { status: 403 });
  }

  let credentials: { email?: unknown; password?: unknown };
  try {
    credentials = (await request.json()) as {
      email?: unknown;
      password?: unknown;
    };
  } catch {
    return NextResponse.json(
      { success: false, message: "Invalid request." },
      { status: 400 },
    );
  }

  let res: Response;
  try {
    res = await fetch(`${API_BASE_URL}/auth/login`, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify({
        email: credentials.email,
        password: credentials.password,
      }),
    });
  } catch {
    return NextResponse.json(
      {
        success: false,
        message: "Could not reach the API. Please try again.",
      },
      { status: 502 },
    );
  }

  let data: LoginApiResponse | null = null;
  try {
    data = (await res.json()) as LoginApiResponse;
  } catch {
    data = null;
  }

  if (!res.ok) {
    return NextResponse.json(
      {
        success: false,
        message:
          typeof data?.message === "string"
            ? data.message
            : "Could not log in.",
      },
      { status: res.status },
    );
  }

  const token = data?.data?.token;
  const user = data?.data?.user;
  if (typeof token !== "string" || !user) {
    return NextResponse.json(
      { success: false, message: "Unexpected sign-in response." },
      { status: 502 },
    );
  }

  const response = NextResponse.json({ user });
  response.cookies.set(SESSION_COOKIE, token, sessionCookieOptions());
  return response;
}
