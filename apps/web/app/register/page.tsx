"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import Link from "next/link";
import { ApiError, authRequest } from "@/lib/api";
import { useToast } from "@/lib/toast";

export default function RegisterPage() {
  const router = useRouter();
  const { toast } = useToast();
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [passwordConfirmation, setPasswordConfirmation] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<string[]>([]);
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function onSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setFieldErrors([]);
    setMessage(null);
    setBusy(true);
    try {
      // Register issues NO token — it returns 201 with the created user.
      // Goes through the Route Handler (no cookie is set); sign in after.
      await authRequest("/register", {
        name,
        email,
        password,
        password_confirmation: passwordConfirmation,
      });
      setMessage("Account created successfully. Please log in.");
      toast("success", "Account created — please sign in.");
      setTimeout(() => router.push("/login"), 1500);
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
        setFieldErrors(err.fieldErrorLines());
        toast("error", err.message);
      } else {
        const message =
          err instanceof Error ? err.message : "Could not register.";
        setError(message);
        toast("error", message);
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
          Create an account
        </h1>
        <form
          onSubmit={onSubmit}
          className="mt-7 space-y-5 rounded-[24px] bg-white p-7 shadow-sm"
        >
          {message && (
            <p className="rounded-2xl bg-mint/70 px-4 py-3 text-sm font-bold text-plum-dark">
              {message}
            </p>
          )}
          {error && (
            <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700" role="alert">
              {error}
            </p>
          )}
          {fieldErrors.length > 0 && (
            <ul className="list-disc space-y-1 rounded-2xl bg-red-50 px-4 py-3 pl-8 text-sm font-medium text-red-700">
              {fieldErrors.map((line) => (
                <li key={line}>{line}</li>
              ))}
            </ul>
          )}
          <label className="block text-sm font-bold text-plum-dark">
            <span>Name</span>
            <input
              type="text"
              required
              autoComplete="name"
              value={name}
              onChange={(e) => setName(e.target.value)}
              className={inputCls}
            />
          </label>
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
              autoComplete="new-password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              className={inputCls}
            />
          </label>
          <label className="block text-sm font-bold text-plum-dark">
            <span>Confirm password</span>
            <input
              type="password"
              required
              autoComplete="new-password"
              value={passwordConfirmation}
              onChange={(e) => setPasswordConfirmation(e.target.value)}
              className={inputCls}
            />
          </label>
          <button
            type="submit"
            className="inline-flex min-h-11 w-full items-center justify-center rounded-full bg-plum-dark px-7 py-3 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-60"
            disabled={busy}
          >
            {busy ? "Creating account…" : "Create account"}
          </button>
        </form>
        <p className="mt-5 text-center text-sm font-medium text-plum-mid">
          Already have an account?{" "}
          <Link href="/login" className="font-bold text-purple underline">
            Log in
          </Link>
          .
        </p>
      </div>
    </section>
  );
}
