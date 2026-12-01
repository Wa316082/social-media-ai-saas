"use client";

/**
 * Auth state (Module 6): the session lives ONLY in the httpOnly
 * `socirova_session` cookie, set/cleared by the Next.js Route Handlers
 * (`app/api/auth/*`). No token or user is ever written to browser
 * storage, so browser JavaScript cannot read the token at all, and an
 * XSS flaw cannot steal the session.
 *
 * AuthProvider loads the current user from the server (GET /api/v1/user
 * through the same-origin proxy) and exposes { user, loading, refresh,
 * logout }. While loading, protected pages show a loading state instead
 * of flashing a login form. A 401 from any proxied API call means the
 * session died: the user is cleared, a toast is shown, the stale cookie
 * is dropped, and protected pages leave for /login.
 */
import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useRef,
  useState,
  type ReactNode,
} from "react";
import { useRouter } from "next/navigation";
import {
  ApiError,
  apiGet,
  authRequest,
  setUnauthorizedHandler,
  type AuthUser,
  type LogoutResponse,
} from "./api";
import { useToast } from "./toast";

interface AuthContextValue {
  user: AuthUser | null;
  loading: boolean;
  refresh: () => Promise<void>;
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth must be used inside AuthProvider");
  return ctx;
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const router = useRouter();
  const { toast } = useToast();
  const [user, setUser] = useState<AuthUser | null>(null);
  const [loading, setLoading] = useState(true);
  const userRef = useRef<AuthUser | null>(null);
  userRef.current = user;
  // Guards the fire-and-forget cookie clear so rapid 401s do not spam
  // the logout handler.
  const clearingRef = useRef(false);

  /**
   * Drop the httpOnly cookie via the logout Route Handler. JS cannot
   * clear an httpOnly cookie itself, so this round-trips the server —
   * and the handler clears the cookie even when the Laravel call fails,
   * so the local session is gone either way.
   */
  const clearSessionCookie = useCallback(() => {
    if (clearingRef.current) return;
    clearingRef.current = true;
    void fetch("/api/auth/logout", {
      method: "POST",
      credentials: "same-origin",
    })
      .catch(() => undefined)
      .finally(() => {
        clearingRef.current = false;
      });
  }, []);

  const refresh = useCallback(async () => {
    try {
      const me = await apiGet<AuthUser>("/user");
      setUser(me);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        // Not signed in (or the session died) — the unauthorized
        // handler below toasts / redirects when that applies.
        setUser(null);
      }
      // Any other failure (API down, network blip) leaves the previous
      // user in place: a transient error must not sign the user out.
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  // Central 401 handling for every proxied API call (registered in
  // lib/api.ts). A 401 on the first load for an anonymous visitor is
  // expected and stays silent; it only toasts / clears / redirects when
  // there was a session to lose, or the user is on a protected page.
  useEffect(() => {
    setUnauthorizedHandler(() => {
      const hadUser = userRef.current !== null;
      const onProtectedPage =
        window.location.pathname.startsWith("/app/");
      setUser(null);
      setLoading(false);
      if (hadUser) {
        toast("error", "Your session expired — please sign in again.");
      }
      if (hadUser || onProtectedPage) {
        // Drop the stale cookie, otherwise middleware keeps bouncing
        // /login straight back to /app.
        clearSessionCookie();
        if (onProtectedPage) {
          router.replace("/login");
        }
      }
    });
    return () => setUnauthorizedHandler(null);
  }, [router, toast, clearSessionCookie]);

  const logout = useCallback(async () => {
    let revoked = false;
    try {
      const res = await authRequest<LogoutResponse>("/logout", {});
      revoked = res.revoked;
    } catch {
      // The logout handler clears the cookie even when Laravel is
      // unreachable, so the local session is gone either way — the
      // toast below says the server side could not be confirmed.
      revoked = false;
    }
    setUser(null);
    if (revoked) {
      toast("success", "Signed out.");
    } else {
      toast(
        "error",
        "Signed out on this device — the server could not confirm the sign-out, so sign in again if you are asked to.",
      );
    }
    router.push("/login");
  }, [router, toast]);

  return (
    <AuthContext.Provider value={{ user, loading, refresh, logout }}>
      {children}
    </AuthContext.Provider>
  );
}

/**
 * Gate a page behind login. Returns the signed-in user once known, or
 * null while checking / when redirecting. Middleware already redirects
 * /app/* without a cookie; this is the second layer, for a cookie whose
 * token Laravel rejects.
 */
export function useRequireLogin(): AuthUser | null {
  const { user, loading } = useAuth();
  const router = useRouter();

  useEffect(() => {
    if (!loading && !user) {
      router.replace("/login");
    }
  }, [loading, user, router]);

  return user;
}
