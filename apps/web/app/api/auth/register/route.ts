import { isSafeWriteOrigin } from "@/lib/same-origin";
import { NextRequest, NextResponse } from "next/server";
import { API_BASE_URL } from "@/lib/api-server";

/**
 * POST /api/auth/register — forwards the registration to Laravel
 * server-side and returns its response (status + JSON) unchanged.
 * Register issues NO token, so no cookie is set here — the new account
 * signs in through /api/auth/login afterwards.
 */
export async function POST(request: NextRequest) {
  if (!isSafeWriteOrigin(request)) {
    return NextResponse.json({ message: "Forbidden origin." }, { status: 403 });
  }

  const rawBody = await request.text();

  let res: Response;
  try {
    res = await fetch(`${API_BASE_URL}/auth/register`, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: rawBody,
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

  const text = await res.text();
  return new NextResponse(text, {
    status: res.status,
    headers: { "Content-Type": "application/json" },
  });
}
