"use client";

/**
 * Auth state for this dev phase: the Sanctum token and the signed-in user
 * are stored in localStorage. This is NOT a production session design —
 * a real session would use httpOnly cookies / a server session. Every API
 * call is client-side and reads the token from here (see lib/api.ts).
 */
import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import type { AuthUser } from "./api";
import { TOKEN_KEY } from "./api";

const USER_KEY = "socirova_user";

export function getToken(): string | null {
  if (typeof window === "undefined") return null;
  return window.localStorage.getItem(TOKEN_KEY);
}

export function setToken(token: string, user: AuthUser | null): void {
  window.localStorage.setItem(TOKEN_KEY, token);
  if (user) {
    window.localStorage.setItem(USER_KEY, JSON.stringify(user));
  } else {
    window.localStorage.removeItem(USER_KEY);
  }
}

export function clearToken(): void {
  window.localStorage.removeItem(TOKEN_KEY);
  window.localStorage.removeItem(USER_KEY);
}

export function getUser(): AuthUser | null {
  if (typeof window === "undefined") return null;
  const raw = window.localStorage.getItem(USER_KEY);
  if (!raw) return null;
  try {
    return JSON.parse(raw) as AuthUser;
  } catch {
    return null;
  }
}

/**
 * Gate a page behind login. Returns the token once it is known to exist,
 * or null while checking / when redirecting. When there is no token the
 * user is sent to /login.
 */
export function useRequireLogin(): string | null {
  const router = useRouter();
  const [token, setTokenState] = useState<string | null>(null);

  useEffect(() => {
    const t = getToken();
    if (!t) {
      router.replace("/login");
    } else {
      setTokenState(t);
    }
  }, [router]);

  return token;
}

/** Small logout button for the site header. Clears the token and goes to /login. */
export function LogoutButton() {
  const router = useRouter();
  const [signedIn, setSignedIn] = useState(false);

  useEffect(() => {
    setSignedIn(getToken() !== null);
  }, []);

  if (!signedIn) return null;

  return (
    <button
      type="button"
      className="rounded-full bg-white/40 px-4 py-2 text-sm font-bold text-plum-dark transition hover:bg-white/70"
      onClick={() => {
        clearToken();
        setSignedIn(false);
        router.push("/login");
      }}
    >
      Log out
    </button>
  );
}
