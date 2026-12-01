"use client";

import { Suspense, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import Link from "next/link";
import { ApiError, authRequest, type LoginResponse } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { useToast } from "@/lib/toast";

function LoginForm() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const { refresh } = useAuth();
  const { toast } = useToast();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  // Only ever redirect back inside the app — anything else falls back
  // to the billing plans page (no open redirect).
  const rawNext = searchParams.get("next");
  const next =
    rawNext && rawNext.startsWith("/app/") ? rawNext : "/app/billing/plans";

  async function onSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setBusy(true);
    try {
      // Signs in through the Route Handler, which stores the token in
      // the httpOnly cookie — the browser never sees it.
      const data = await authRequest<LoginResponse>("/login", {
        email,
        password,
      });
      await refresh();
      toast("success", `Welcome back, ${data.user.name}.`);
      router.push(next);
    } catch (err) {
      const message =
        err instanceof ApiError && err.status === 401
          ? "Invalid credentials."
          : (err instanceof Error ? err.message : "Could not log in.");
      setError(message);
      toast("error", message);
    } finally {
      setBusy(false);
    }
  }

  const inputCls =
    "mt-1.5 w-full rounded-2xl border border-purple/30 bg-white px-4 py-3 text-sm font-medium text-plum outline-none focus:border-purple focus:ring-2 focus:ring-lavender";

  return (
    <section className="bg-lilac pt-12 pb-16">
      <div className="mx-auto max-w-md px-4 sm:px-6">
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          Log in
        </h1>
        <form
          onSubmit={onSubmit}
          className="mt-7 space-y-5 rounded-[24px] bg-white p-7 shadow-sm"
        >
          {error && (
            <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700" role="alert">
              {error}
            </p>
          )}
          <label className="block text-sm font-bold text-plum-dark">
            <span>Email</span>
            <input
              type="email"
              required
              autoComplete="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              className={inputCls}
            />
          </label>
          <label className="block text-sm font-bold text-plum-dark">
            <span>Password</span>
            <input
              type="password"
              required
              autoComplete="current-password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              className={inputCls}
            />
          </label>
          <button
            type="submit"
            className="inline-flex min-h-11 w-full items-center justify-center rounded-full bg-plum-dark px-7 py-3 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-60"
            disabled={busy}
          >
            {busy ? "Logging in…" : "Log in"}
          </button>
        </form>
        <p className="mt-5 text-center text-sm font-medium text-plum-mid">
          No account yet?{" "}
          <Link href="/register" className="font-bold text-purple underline">
            Create one
          </Link>
          .
        </p>
      </div>
    </section>
  );
}

export default function LoginPage() {
  return (
    <Suspense fallback={<p className="mx-auto max-w-md px-4 py-12 sm:px-6">Loading…</p>}>
      <LoginForm />
    </Suspense>
  );
}
