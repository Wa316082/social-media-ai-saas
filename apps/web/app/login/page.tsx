"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import Link from "next/link";
import { ApiError, apiPost, type LoginResponse } from "@/lib/api";
import { setToken } from "@/lib/auth";

export default function LoginPage() {
  const router = useRouter();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function onSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setBusy(true);
    try {
      const data = await apiPost<LoginResponse>("/auth/login", {
        email,
        password,
      });
      setToken(data.token, data.user);
      router.push("/app/billing/plans");
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        setError("Invalid credentials.");
      } else {
        setError(err instanceof Error ? err.message : "Could not log in.");
      }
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
