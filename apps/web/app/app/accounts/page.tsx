"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import {
  ApiError,
  apiGet,
  type Subscription,
  type SubscriptionResponse,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import { connectedAccountsLimit } from "@/lib/entitlements";
import { useToast } from "@/lib/toast";
import { useWorkspaces } from "@/lib/useWorkspaces";
import CreateWorkspaceForm from "@/components/CreateWorkspaceForm";

/**
 * Social accounts (Module 7) — the control centre for the user's whole
 * social presence. The network list is exactly the Business Settings
 * catalog in the docs (§16.1): Facebook, Instagram, LinkedIn, X,
 * Pinterest, TikTok and YouTube. Listing a network does NOT connect it.
 *
 * HONEST STATE: OAuth is not built yet (docs Phase 7.1), so every card
 * is `coming_soon` with a disabled Connect button. No fake connected
 * account, avatar, username or "connected" badge is ever rendered.
 * Each card takes a `status` prop — `coming_soon | connected | error` —
 * so when OAuth lands, this page is where Connect buttons become live;
 * only `coming_soon` is used today.
 */
type NetworkStatus = "coming_soon" | "connected" | "error";

interface Network {
  key: string;
  name: string;
  blurb: string;
  /** Pastel tile colour for the network's initial. */
  tile: string;
}

const NETWORKS: Network[] = [
  {
    key: "facebook",
    name: "Facebook",
    blurb: "Pages — publish posts and schedule them from one place.",
    tile: "bg-sky",
  },
  {
    key: "instagram",
    name: "Instagram",
    blurb: "Business accounts — feed posts, Reels and Stories.",
    tile: "bg-lilac-deep",
  },
  {
    key: "linkedin",
    name: "LinkedIn",
    blurb: "Company pages and personal profiles for B2B posts.",
    tile: "bg-cyan",
  },
  {
    key: "x",
    name: "X",
    blurb: "Posts and threads, scheduled alongside everything else.",
    tile: "bg-mist",
  },
  {
    key: "pinterest",
    name: "Pinterest",
    blurb: "Boards and Pins for visual, searchable content.",
    tile: "bg-lilac-deep",
  },
  {
    key: "tiktok",
    name: "TikTok",
    blurb: "Short-form video, published when your audience is online.",
    tile: "bg-cyan",
  },
  {
    key: "youtube",
    name: "YouTube",
    blurb: "Videos and Shorts with titles and descriptions.",
    tile: "bg-sky",
  },
];

function NetworkCard({
  network,
  status,
}: {
  network: Network;
  status: NetworkStatus;
}) {
  return (
    <article className="flex flex-col rounded-[24px] bg-white p-6 shadow-sm">
      <div className="flex items-start justify-between gap-3">
        <span
          aria-hidden="true"
          className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl ${network.tile} text-xl font-extrabold text-plum-dark`}
        >
          {network.name.charAt(0)}
        </span>
        {status === "coming_soon" && (
          <span className="rounded-full bg-lilac px-3 py-1 text-xs font-extrabold text-plum-dark">
            Coming soon
          </span>
        )}
        {status === "connected" && (
          <span className="rounded-full bg-mint px-3 py-1 text-xs font-extrabold text-plum-dark">
            Connected
          </span>
        )}
        {status === "error" && (
          <span className="rounded-full bg-red-50 px-3 py-1 text-xs font-extrabold text-red-700">
            Needs attention
          </span>
        )}
      </div>
      <h2 className="mt-4 text-xl font-extrabold text-plum-dark">
        {network.name}
      </h2>
      <p className="mt-1 flex-1 text-sm font-medium text-plum-mid">
        {network.blurb}
      </p>
      {status === "coming_soon" && (
        <>
          <p className="mt-3 text-sm font-medium text-plum-mid">
            Connecting {network.name} isn&apos;t available yet. When it
            lands, you&apos;ll connect here through official OAuth and
            publish and schedule from one place — with token health shown
            on this card.
          </p>
          <button
            type="button"
            disabled
            className="mt-5 inline-flex min-h-11 w-full items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50"
          >
            Connect
          </button>
        </>
      )}
      {status === "connected" && (
        <p className="mt-3 text-sm font-medium text-plum-mid">
          Connected — token health and account details will show here.
        </p>
      )}
      {status === "error" && (
        <p className="mt-3 text-sm font-medium text-plum-mid">
          This connection needs attention — reconnect it to keep publishing.
        </p>
      )}
    </article>
  );
}

export default function AccountsPage() {
  const user = useRequireLogin();
  const { toast } = useToast();
  const { workspaces, selectedId, selected, loading: wsLoading } =
    useWorkspaces();
  const [subscription, setSubscription] = useState<Subscription | null>(null);
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    if (!user || !selectedId) {
      setLoading(false);
      return;
    }
    setLoading(true);
    try {
      const res = await apiGet<SubscriptionResponse>(
        `/workspaces/${selectedId}/billing/subscription`,
      );
      setSubscription(res.data);
    } catch (err) {
      // A 401 is handled centrally; a failed lookup just means the
      // plan limit line is hidden — the page is still usable.
      if (err instanceof ApiError && err.status === 401) return;
      toast(
        "error",
        err instanceof Error
          ? err.message
          : "Could not load your subscription.",
      );
    } finally {
      setLoading(false);
    }
  }, [user, selectedId, toast]);

  useEffect(() => {
    void load();
  }, [load]);

  if (!user) {
    return (
      <div className="py-8 text-center">
        <p className="text-sm font-bold text-plum-mid">Checking your login…</p>
      </div>
    );
  }

  const accountsLimit = connectedAccountsLimit(subscription?.entitlements);

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          Social accounts
        </h1>
        <p className="mt-2 max-w-2xl text-sm font-bold text-plum-mid">
          Connect your social profiles once, then publish and schedule
          from one place
          {selected ? ` for ${selected.name}` : ""}. Connecting accounts
          isn&apos;t available yet — it arrives with the OAuth module.
        </p>
        {!loading && accountsLimit !== null && (
          <p className="mt-2 text-sm font-bold text-plum-dark">
            Your plan includes up to {accountsLimit} connected{" "}
            {accountsLimit === 1 ? "account" : "accounts"}.
          </p>
        )}
      </header>

      {!wsLoading && workspaces.length === 0 && <CreateWorkspaceForm />}

      {wsLoading || loading ? (
        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          {[0, 1, 2].map((i) => (
            <div
              key={i}
              className="animate-pulse rounded-[24px] bg-white p-6 shadow-sm"
            >
              <div className="h-12 w-12 rounded-2xl bg-mist" />
              <div className="mt-4 h-5 w-32 rounded-full bg-mist" />
              <div className="mt-3 h-4 w-full rounded-full bg-mist" />
              <div className="mt-2 h-4 w-3/4 rounded-full bg-mist" />
            </div>
          ))}
        </div>
      ) : (
        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          {NETWORKS.map((network) => (
            <NetworkCard
              key={network.key}
              network={network}
              status="coming_soon"
            />
          ))}
        </div>
      )}

      <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
        <h2 className="text-xl font-extrabold text-plum-dark">
          What connecting will do
        </h2>
        <ul className="mt-3 list-disc space-y-1.5 pl-5 text-sm font-medium text-plum-mid">
          <li>
            Publish and schedule posts to every connected network from one
            place — no more switching between apps.
          </li>
          <li>
            Tokens are stored encrypted and refreshed automatically; if a
            token expires or a network revokes access, this page will flag
            the account so you can reconnect it.
          </li>
          <li>
            Each network needs its own approved integration, so accounts
            will open one at a time as they are ready.
          </li>
        </ul>
        <p className="mt-4 text-sm font-medium text-plum-mid">
          <Link href="/app/dashboard" className="font-bold text-purple underline">
            Back to dashboard
          </Link>
        </p>
      </section>
    </div>
  );
}
