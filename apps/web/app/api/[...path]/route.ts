import { isSafeWriteOrigin } from "@/lib/same-origin";
import { NextRequest, NextResponse } from "next/server";
import { API_BASE_URL, SESSION_COOKIE } from "@/lib/api-server";

/**
 * Same-origin API proxy (Module 6): /api/v1/* → Laravel.
 *
 * The browser calls this handler (relative URL, same origin) instead of
 * Laravel directly. The handler reads the Sanctum token from the
 * httpOnly `socirova_session` cookie — browser JavaScript never sees
 * it — and forwards the request with `Authorization: Bearer <token>`.
 * This is the ONLY place that builds an Authorization header.
 *
 * The Laravel response is returned unchanged (status + JSON body), so
 * the client-side envelope unwrapping in lib/api.ts keeps working.
 * Without a cookie the proxy answers 401 itself, without touching
 * Laravel.
 *
 * Multipart uploads (Module 10: POST .../content/media) are forwarded
 * as a raw body with the browser's own `multipart/form-data; boundary`
 * header — they are NEVER re-encoded as JSON, which would destroy the
 * file. Every other call still sends JSON exactly as before.
 */
async function proxy(
  request: NextRequest,
  context: { params: Promise<{ path: string[] }> },
) {
  const token = request.cookies.get(SESSION_COOKIE)?.value;
  if (!token) {
    return NextResponse.json(
      { success: false, message: "Not signed in." },
      { status: 401 },
    );
  }

  if (!isSafeWriteOrigin(request)) {
    return NextResponse.json({ success: false, message: "Forbidden origin." }, { status: 403 });
  }

  const { path } = await context.params;
  // The proxy is mounted at /api/v1/* in Next, and API_BASE_URL already
  // ends in /api/v1 — so the first captured segment is the version and
  // is dropped, otherwise Laravel would see /api/v1/v1/... (404).
  const segments = path[0] === "v1" ? path.slice(1) : path;
  const url = `${API_BASE_URL}/${segments.join("/")}${request.nextUrl.search}`;

  const headers: Record<string, string> = {
    Accept: "application/json",
    Authorization: `Bearer ${token}`,
  };

  let body: BodyInit | undefined;
  if (request.method !== "GET" && request.method !== "HEAD") {
    const contentType = request.headers.get("content-type") ?? "";
    if (contentType.startsWith("multipart/form-data")) {
      // Media upload: forward the raw multipart body untouched, with
      // the browser's boundary header. No JSON encoding, no re-parse.
      body = await request.arrayBuffer();
      headers["Content-Type"] = contentType;
    } else {
      const text = await request.text();
      if (text) {
        body = text;
        headers["Content-Type"] = "application/json";
      }
    }
  }

  let res: Response;
  try {
    res = await fetch(url, { method: request.method, headers, body });
  } catch {
    return NextResponse.json(
      { success: false, message: "Could not reach the API." },
      { status: 502 },
    );
  }

  const text = await res.text();
  return new NextResponse(text, {
    status: res.status,
    headers: { "Content-Type": "application/json" },
  });
}

export { proxy as GET, proxy as POST, proxy as PUT, proxy as PATCH, proxy as DELETE };
