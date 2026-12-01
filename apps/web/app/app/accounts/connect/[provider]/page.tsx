"use client";

import { Suspense, useCallback, useEffect, useState } from "react";
import { useParams, useRouter, useSearchParams } from "next/navigation";
import Link from "next/link";
import {
  ApiError,
  apiGet,
  apiPost,
  type FacebookPagesResponse,
  type FinalizeResponse,
  type PagePickerPage,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import { useToast } from "@/lib/toast";
import { useWorkspaces } from "@/lib/useWorkspaces";

const btnDark =
  "inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50";
const btnLight =
  "inline-flex min-h-11 items-center justify-center rounded-full bg-white px-5 py-2.5 text-sm font-bold text-plum-dark shadow-sm transition hover:bg-lilac-deep";

/**
 * Facebook Page picker (Module 9, docs Phase 7.1).
 *
 * When the OAuth callback finds 2+ Facebook Pages, the server redirects
 * here with ?pending={token} — to /app/accounts/connect/facebook for a
 * Facebook connect, or /app/accounts/connect/instagram for an Instagram
 * connect (same Page picker; the backend enforces the Instagram
 * business-account requirement for Instagram). This page lists the
 * Pages, the user picks one, and POST .../{provider}/finalize finishes
 * the connection. No Page is ever connected without the user choosing
 * it.
 */
function PageCard({
  page,
  selected,
  onSelect,
}: {
  page: PagePickerPage;
  selected: boolean;
  onSelect: () => void;
}) {
  const hasInstagram = page.instagram_business_account_id !== null;
  return (
    <li>
      <button
        type="button"
        onClick={onSelect}
        aria-pressed={selected}
        className={`flex w-full items-start gap-4 rounded-[20px] border-2 p-5 text-left transition ${
          selected
            ? "border-plum-dark bg-lilac/60"
            : "border-mist bg-white hover:border-purple/50"
        }`}
      >
        <span
          aria-hidden="true"
          className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-sky text-xl font-extrabold text-plum-dark"
        >
          {page.name.charAt(0)}
        </span>
        <span className="min-w-0 flex-1">
          <span className="block truncate text-base font-extrabold text-plum-dark">
            {page.name}
          </span>
          <span className="block text-sm font-medium text-plum-mid">
            {page.category}
          </span>
          {hasInstagram ? (
            <span className="mt-2 inline-block rounded-full bg-mint px-3 py-1 text-xs font-extrabold text-plum-dark">
              Instagram business account linked
            </span>
          ) : (
            <span className="mt-2 block text-xs font-bold text-plum-mid">
              No Instagram business account is linked to this Page — you
              can connect it for Facebook, but Instagram posting from
              this Page won&apos;t be available.
            </span>
          )}
        </span>
        <span
          aria-hidden="true"
          className={`mt-1 flex h-6 w-6 shrink-0 items-center justify-center rounded-full border-2 ${
            selected ? "border-plum-dark bg-plum-dark text-white" : "border-purple/40 bg-white"
          }`}
        >
          {selected ? "✓" : ""}
        </span>
      </button>
    </li>
  );
}

function PickerContent() {
  const user = useRequireLogin();
  const { toast } = useToast();
  const router = useRouter();
  const searchParams = useSearchParams();
  const params = useParams();
  const provider =
    typeof params.provider === "string" ? params.provider : "";
  const isInstagram = provider === "instagram";
  const validProvider = provider === "facebook" || isInstagram;
  const pending = searchParams.get("pending");
  const { selectedId, selected, loading: wsLoading } = useWorkspaces();

  const [pages, setPages] = useState<PagePickerPage[]>([]);
  const [selectedPageId, setSelectedPageId] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [confirming, setConfirming] = useState(false);

  const load = useCallback(async () => {
    if (!user || !selectedId || !pending || !validProvider) {
      setLoading(false);
      return;
    }
    setLoading(true);
    setError(null);
    try {
      const res = await apiGet<FacebookPagesResponse>(
        `/workspaces/${selectedId}/social-accounts/${provider}/pages?pending=${encodeURIComponent(pending)}`,
      );
      setPages(res.pages);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      const message =
        err instanceof Error ? err.message : "Could not load your Pages.";
      setError(message);
      toast("error", message);
    } finally {
      setLoading(false);
    }
  }, [user, selectedId, pending, provider, validProvider, toast]);

  useEffect(() => {
    void load();
  }, [load]);

  const confirm = useCallback(async () => {
    if (!selectedId || !pending || !selectedPageId || confirming || !validProvider) return;
    setConfirming(true);
    try {
      const res = await apiPost<FinalizeResponse>(
        `/workspaces/${selectedId}/social-accounts/${provider}/finalize`,
        { pending, page_id: selectedPageId },
      );
      toast("success", `${res.account.name} connected.`);
      router.push("/app/accounts");
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      toast(
        "error",
        err instanceof Error ? err.message : "Could not connect this Page.",
      );
    } finally {
      setConfirming(false);
    }
  }, [selectedId, pending, selectedPageId, confirming, provider, validProvider, toast, router]);

  if (!user) {
    return (
      <div className="py-8 text-center">
        <p className="text-sm font-bold text-plum-mid">Checking your login…</p>
      </div>
    );
  }

  if (!validProvider) {
    return (
      <div className="space-y-6">
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          Choose a Facebook Page
        </h1>
        <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7" role="alert">
          <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
            This picker only serves Facebook and Instagram connections.
            Start again from the accounts page.
          </p>
          <Link href="/app/accounts" className={`${btnDark} mt-4`}>
            Back to social accounts
          </Link>
        </section>
      </div>
    );
  }

  if (!pending) {
    return (
      <div className="space-y-6">
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          Choose a Facebook Page
        </h1>
        <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7" role="alert">
          <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
            This page needs a pending connection — it is only reached from
            the {isInstagram ? "Instagram" : "Facebook"} login flow. Start
            again from the accounts page.
          </p>
          <Link href="/app/accounts" className={`${btnDark} mt-4`}>
            Back to social accounts
          </Link>
        </section>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          Choose a Facebook Page
        </h1>
        <p className="mt-2 max-w-2xl text-sm font-bold text-plum-mid">
          Your Facebook account has more than one Page
          {selected ? ` for ${selected.name}` : ""}. Pick the Page to
          connect — only that Page will be used for publishing.
          {isInstagram
            ? " For Instagram, the Page must have a linked Instagram business account."
            : ""}
        </p>
      </header>

      {error && (
        <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7" role="alert">
          <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
            {error}
          </p>
          <button type="button" onClick={() => void load()} className={`${btnDark} mt-4`}>
            Try again
          </button>
        </section>
      )}

      {wsLoading || loading ? (
        <div className="space-y-3">
          {[0, 1].map((i) => (
            <div
              key={i}
              className="animate-pulse rounded-[20px] bg-white p-5 shadow-sm"
            >
              <div className="h-12 w-12 rounded-2xl bg-mist" />
              <div className="mt-3 h-5 w-48 rounded-full bg-mist" />
              <div className="mt-2 h-4 w-32 rounded-full bg-mist" />
            </div>
          ))}
        </div>
      ) : (
        !error && (
          <>
            {pages.length === 0 ? (
              <section className="rounded-[24px] bg-white p-6 text-center shadow-sm sm:p-7">
                <p className="text-sm font-bold text-plum-mid">
                  No Facebook Pages were found on this account. A Page is
                  needed to connect Facebook — create one on Facebook and
                  try again.
                </p>
              </section>
            ) : (
              <ul className="space-y-3">
                {pages.map((page) => (
                  <PageCard
                    key={page.id}
                    page={page}
                    selected={selectedPageId === page.id}
                    onSelect={() => setSelectedPageId(page.id)}
                  />
                ))}
              </ul>
            )}
            <div className="flex flex-wrap gap-2">
              <button
                type="button"
                disabled={!selectedPageId || confirming}
                onClick={() => void confirm()}
                className={btnDark}
              >
                {confirming ? "Connecting…" : "Connect this Page"}
              </button>
              <Link href="/app/accounts" className={btnLight}>
                Cancel
              </Link>
            </div>
          </>
        )
      )}
    </div>
  );
}

export default function PagePickerPage() {
  return (
    <Suspense
      fallback={
        <div className="py-8 text-center">
          <p className="text-sm font-bold text-plum-mid">Loading Pages…</p>
        </div>
      }
    >
      <PickerContent />
    </Suspense>
  );
}
