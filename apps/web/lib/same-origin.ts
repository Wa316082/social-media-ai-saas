import type { NextRequest } from "next/server";

/** CSRF defense for cookie-authenticated BFF writes. */
export function isSafeWriteOrigin(request: NextRequest): boolean {
  if (["GET", "HEAD", "OPTIONS"].includes(request.method)) return true;

  const candidate = request.headers.get("origin") ?? request.headers.get("referer");
  if (!candidate) return false;

  try {
    return new URL(candidate).origin === request.nextUrl.origin;
  } catch {
    return false;
  }
}
