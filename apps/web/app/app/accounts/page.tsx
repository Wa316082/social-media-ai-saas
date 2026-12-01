"use client";

import { Suspense, useCallback, useEffect, useRef, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import Link from "next/link";
import {
  ApiError,
  apiGet,
  apiPost,
  type ConnectResponse,
  type SocialAccount,
  type SocialAccountsResponse,
  type SocialProviderEntry,
  type Subscription,
  type SubscriptionResponse,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import { connectedAccountsLimit, formatDate } from "@/lib/entitlements";
import { useToast } from "@/lib/toast";
import { useWorkspaces } from "@/lib/useWorkspaces";
import CreateWorkspaceForm from "@/components/CreateWorkspaceForm";

/**
 * Social accounts (Module 9, docs Phase 7.1) — the control centre for
 * the user's whole social presence. The network list is exactly the
 * Business Settings catalog in the docs (§16.1): Facebook, Instagram,
 * LinkedIn, X, Pinterest, TikTok and YouTube. The list itself comes
 * from GET /workspaces/{id}/social-accounts; the static table below
 * only carries the design (tile colour + blurb) for each provider.
 *
 * HONEST STATE: a connected card only ever renders from a real API row
 * — no fake account, avatar, username or "connected" badge is invented.
 * A provider the API does not list renders as not configured, and a
 * "test" provider entry renders only when the API lists one (dev-only
 * test mode). Tokens are encrypted server-side and never leave the API.
 */

const btnDark =
  "inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50";
const btnLight =
  "inline-flex min-h-11 items-center justify-center rounded-full bg-white px-5 py-2.5 text-sm font-bold text-plum-dark shadow-sm transition hover:bg-lilac-deep";

/** Where the README documents the per-provider app setup. */
const README_SETUP_URL =
  "https://github.com/Wa316082/social-media-ai-saas/blob/main/apps/web/README.md#connecting-social-accounts";

interface NetworkMeta {
  key: string;
  blurb: string;
  /** Pastel tile colour for the network's initial. */
  tile: string;
}

const NETWORK_META: Record<string, NetworkMeta> = {
  facebook: {
    key: "facebook",
    blurb: "Pages — publish posts and schedule them from one place.",
    tile: "bg-sky",
  },
  instagram: {
    key: "instagram",
    blurb: "Business accounts — feed posts, Reels and Stories.",
    tile: "bg-lilac-deep",
  },
  linkedin: {
    key: "linkedin",
    blurb: "Company pages and personal profiles for B2B posts.",
    tile: "bg-cyan",
  },
  x: {
    key: "x",
    blurb: "Posts and threads, scheduled alongside everything else.",
    tile: "bg-mist",
  },
  pinterest: {
    key: "pinterest",
    blurb: "Boards and Pins for visual, searchable content.",
    tile: "bg-lilac-deep",
  },
  tiktok: {
    key: "tiktok",
    blurb: "Short-form video, published when your audience is online.",
    tile: "bg-cyan",
  },
  youtube: {
    key: "youtube",
    blurb: "Videos and Shorts with titles and descriptions.",
    tile: "bg-sky",
  },
  test: {
    key: "test",
    blurb: "Simulated provider for testing — no real account.",
    tile: "bg-mist",
  },
};

/** Fallback order when the API lists a provider with no static entry. */
const FALLBACK_ORDER = [
  "facebook",
  "instagram",
  "linkedin",
  "x",
  "pinterest",
  "tiktok",
  "youtube",
  "test",
];

/**
 * Token health for the pill on a connected account. Derived from the
 * list response itself (status + expires_at) — the dedicated health
 * endpoint (GET .../social-accounts/{id}/health) returns the same
 * values. The rule mirrors the server's health(): expired when the
 * token is past its expiry, expiring when it runs out within 24 hours.
 */
type Health = "healthy" | "expiring" | "expired" | "error";

function healthOf(account: SocialAccount): Health {
  if (account.status === "error") return "error";
  if (account.status === "expired") return "expired";
  if (account.expires_at) {
    const ms = new Date(account.expires_at).getTime() - Date.now();
    if (!Number.isNaN(ms)) {
      if (ms <= 0) return "expired";
      if (ms < 24 * 60 * 60 * 1000) return "expiring";
    }
  }
  return "healthy";
}

function healthPillClass(health: Health): string {
  if (health === "healthy") return "bg-mint text-plum-dark";
  if (health === "expiring") return "bg-amber-400 text-plum-dark";
  return "bg-red-50 text-red-700";
}

function healthLabel(health: Health): string {
  if (health === "healthy") return "Healthy";
  if (health === "expiring") return "Expiring soon";
  if (health === "expired") return "Expired";
  return "Needs attention";
}

function ConnectedAccountRow({
  account,
  onDisconnect,
  onReconnect,
  disconnectArmed,
  onArmDisconnect,
  busy,
}: {
  account: SocialAccount;
  onDisconnect: (account: SocialAccount) => void;
  onReconnect: (provider: string) => void;
  disconnectArmed: boolean;
  onArmDisconnect: (accountId: number | null) => void;
  busy: boolean;
}) {
  const health = healthOf(account);
  return (
    <li className="rounded-2xl bg-lilac/60 p-4">
      <div className="flex items-start gap-3">
        {account.avatar_url ? (
          // Plain <img>: avatars are remote provider URLs, not local assets.
          <img
            src={account.avatar_url}
            alt=""
            className="h-10 w-10 shrink-0 rounded-full object-cover"
          />
        ) : (
          <span
            aria-hidden="true"
            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white text-base font-extrabold text-plum-dark"
          >
            {(account.name || "?").charAt(0)}
          </span>
        )}
        <div className="min-w-0 flex-1">
          <p className="truncate text-sm font-extrabold text-plum-dark">
            {account.name}
            {account.is_test && (
              <span className="ml-2 rounded-full bg-amber-400 px-2 py-0.5 text-xs font-extrabold text-plum-dark">
                TEST
              </span>
            )}
          </p>
          {account.username && (
            <p className="truncate text-sm font-medium text-plum-mid">
              @{account.username}
            </p>
          )}
          <p className="mt-0.5 text-xs font-medium text-plum-mid">
            Connected {formatDate(account.connected_at)}
            {account.expires_at
              ? ` · expires ${formatDate(account.expires_at)}`
              : ""}
          </p>
        </div>
        <span
          className={`shrink-0 rounded-full px-3 py-1 text-xs font-extrabold ${healthPillClass(health)}`}
        >
          {healthLabel(health)}
        </span>
      </div>
      {account.status === "error" && account.last_error && (
        <p className="mt-3 rounded-xl bg-red-50 px-3 py-2 text-sm font-bold text-red-700" role="alert">
          {account.last_error}
        </p>
      )}
      {account.status === "expired" && (
        <p className="mt-3 text-sm font-medium text-plum-mid">
          This token has expired — reconnect to keep publishing.
        </p>
      )}
      <div className="mt-3 flex flex-wrap gap-2">
        {disconnectArmed ? (
          <>
            <button
              type="button"
              disabled={busy}
              onClick={() => onDisconnect(account)}
              className="inline-flex min-h-10 items-center justify-center rounded-full bg-red-700 px-4 py-2 text-sm font-bold text-white transition hover:bg-red-800 disabled:opacity-50"
            >
              {busy ? "Disconnecting…" : "Sure? Disconnect"}
            </button>
            <button
              type="button"
              disabled={busy}
              onClick={() => onArmDisconnect(null)}
              className={btnLight}
            >
              Keep it
            </button>
          </>
        ) : (
          <>
            <button
              type="button"
              disabled={busy}
              onClick={() => onArmDisconnect(account.id)}
              className={btnLight}
            >
              Disconnect
            </button>
            <button
              type="button"
              disabled={busy}
              onClick={() => onReconnect(account.provider)}
              className={btnLight}
            >
              Reconnect
            </button>
          </>
        )}
      </div>
    </li>
  );
}

function NetworkCard({
  entry,
  limit,
  limitReached,
  connectingAllowed,
  connectingProvider,
  refreshingAccountId,
  disconnectingAccountId,
  armedDisconnectId,
  onConnect,
  onDisconnect,
  onArmDisconnect,
  onRefresh,
}: {
  entry: SocialProviderEntry;
  /** The API limit (null = unlimited) — shown in the limit note. */
  limit: number | null;
  limitReached: boolean;
  connectingAllowed: boolean;
  connectingProvider: string | null;
  refreshingAccountId: number | null;
  disconnectingAccountId: number | null;
  armedDisconnectId: number | null;
  onConnect: (provider: string) => void;
  onDisconnect: (account: SocialAccount) => void;
  onArmDisconnect: (accountId: number | null) => void;
  onRefresh: (account: SocialAccount) => void;
}) {
  const meta = NETWORK_META[entry.provider] ?? {
    key: entry.provider,
    blurb: "",
    tile: "bg-mist",
  };
  const isTest = entry.provider === "test";
  const hasAccounts = entry.accounts.length > 0;
  const hasError = entry.accounts.some((a) => a.status === "error");
  const connectDisabled =
    !entry.configured ||
    !connectingAllowed ||
    limitReached ||
    connectingProvider !== null;
  const connectNote = !entry.configured
    ? "Not configured yet — add the app credentials"
    : !connectingAllowed
      ? "Connecting needs an active subscription or trial"
      : limitReached
        ? `Your plan allows ${limit} connected ${limit === 1 ? "account" : "accounts"} — disconnect one or upgrade to connect another`
        : null;

  return (
    <article
      className={`flex flex-col rounded-[24px] bg-white p-6 shadow-sm ${
        isTest ? "border-2 border-dashed border-purple/50" : ""
      }`}
    >
      <div className="flex items-start justify-between gap-3">
        <span
          aria-hidden="true"
          className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl ${meta.tile} text-xl font-extrabold text-plum-dark`}
        >
          {entry.label.charAt(0)}
        </span>
        {isTest ? (
          <span className="rounded-full bg-amber-400 px-3 py-1 text-xs font-extrabold text-plum-dark">
            TEST
          </span>
        ) : hasError ? (
          <span className="rounded-full bg-red-50 px-3 py-1 text-xs font-extrabold text-red-700">
            Needs attention
          </span>
        ) : hasAccounts ? (
          <span className="rounded-full bg-mint px-3 py-1 text-xs font-extrabold text-plum-dark">
            Connected
          </span>
        ) : !entry.configured ? (
          <span className="rounded-full bg-mist px-3 py-1 text-xs font-extrabold text-plum-mid">
            Not configured
          </span>
        ) : (
          <span className="rounded-full bg-lilac px-3 py-1 text-xs font-extrabold text-plum-dark">
            Ready to connect
          </span>
        )}
      </div>
      <h2 className="mt-4 text-xl font-extrabold text-plum-dark">
        {entry.label}
        {isTest && (
          <span className="text-base font-bold text-plum-mid"> (TEST)</span>
        )}
      </h2>
      <p className="mt-1 flex-1 text-sm font-medium text-plum-mid">
        {meta.blurb}
      </p>

      {!entry.configured && (
        <p className="mt-3 text-sm font-medium text-plum-mid">
          Not configured yet — add the app credentials. See{" "}
          <a
            href={README_SETUP_URL}
            target="_blank"
            rel="noreferrer"
            className="font-bold text-purple underline"
          >
            Connecting social accounts
          </a>{" "}
          in the web app README for what to create for {entry.label}.
        </p>
      )}

      {hasAccounts && (
        <ul className="mt-4 space-y-3">
          {entry.accounts.map((account) => (
            <ConnectedAccountRow
              key={account.id}
              account={account}
              onDisconnect={onDisconnect}
              onReconnect={onConnect}
              disconnectArmed={armedDisconnectId === account.id}
              onArmDisconnect={onArmDisconnect}
              busy={
                disconnectingAccountId === account.id ||
                refreshingAccountId === account.id
              }
            />
          ))}
        </ul>
      )}

      {hasAccounts && entry.accounts.some((a) => a.status !== "error") && (
        <button
          type="button"
          disabled={
            refreshingAccountId !== null || connectingProvider !== null
          }
          onClick={() => {
            const account = entry.accounts[0];
            if (account) onRefresh(account);
          }}
          className={`${btnLight} mt-3 self-start`}
        >
          {refreshingAccountId !== null
            ? "Checking token…"
            : "Check token health"}
        </button>
      )}

      <div className="mt-5">
        <button
          type="button"
          disabled={connectDisabled}
          onClick={() => onConnect(entry.provider)}
          className={`${btnDark} w-full`}
        >
          {connectingProvider === entry.provider
            ? "Connecting…"
            : hasAccounts
              ? `Connect another ${entry.label} account`
              : "Connect"}
        </button>
        {connectNote && (
          <p className="mt-2 text-center text-xs font-bold text-plum-mid">
            {connectNote}
          </p>
        )}
      </div>
    </article>
  );
}

function AccountsContent() {
  const user = useRequireLogin();
  const { toast } = useToast();
  const router = useRouter();
  const searchParams = useSearchParams();
  const connectedParam = searchParams.get("connected");
  const resultParam = searchParams.get("result");
  const messageParam = searchParams.get("message");
  const { workspaces, selectedId, selected, loading: wsLoading } =
    useWorkspaces();

  const [subscription, setSubscription] = useState<Subscription | null>(null);
  const [social, setSocial] = useState<SocialAccountsResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [connectingProvider, setConnectingProvider] = useState<string | null>(null);
  const [disconnectingAccountId, setDisconnectingAccountId] = useState<number | null>(null);
  const [refreshingAccountId, setRefreshingAccountId] = useState<number | null>(null);
  const [armedDisconnectId, setArmedDisconnectId] = useState<number | null>(null);
  // The OAuth callback toast fires at most once per page visit.
  const callbackToastRef = useRef(false);

  const load = useCallback(async () => {
    if (!user || !selectedId) {
      setLoading(false);
      return;
    }
    setLoading(true);
    setError(null);
    try {
      const [subRes, socialRes] = await Promise.all([
        apiGet<SubscriptionResponse>(
          `/workspaces/${selectedId}/billing/subscription`,
        ),
        apiGet<SocialAccountsResponse>(
          `/workspaces/${selectedId}/social-accounts`,
        ),
      ]);
      setSubscription(subRes.data);
      setSocial(socialRes);
    } catch (err) {
      // A 401 is handled centrally; anything else is a real load
      // failure — the page shows the error state, not empty cards.
      if (err instanceof ApiError && err.status === 401) return;
      const message =
        err instanceof Error
          ? err.message
          : "Could not load your social accounts.";
      setError(message);
      toast("error", message);
    } finally {
      setLoading(false);
    }
  }, [user, selectedId, toast]);

  useEffect(() => {
    void load();
  }, [load]);

  // OAuth callback: the server redirected back here with
  // ?connected={provider}&result=success|error&message=... — toast once,
  // then clean the query params so a refresh does not re-toast.
  useEffect(() => {
    if (callbackToastRef.current) return;
    if (!connectedParam && !resultParam) return;
    callbackToastRef.current = true;
    const label =
      (social?.providers.find((p) => p.provider === connectedParam)?.label ??
        NETWORK_META[connectedParam ?? ""]?.key ??
        connectedParam ??
        "Account");
    const pretty = label.charAt(0).toUpperCase() + label.slice(1);
    if (resultParam === "success") {
      toast("success", `${pretty} connected.`);
    } else if (resultParam === "error") {
      toast("error", messageParam || "Connection failed.");
    }
    router.replace("/app/accounts");
  }, [connectedParam, resultParam, messageParam, social, toast, router]);

  const connect = useCallback(
    async (provider: string) => {
      if (!selectedId || connectingProvider) return;
      setConnectingProvider(provider);
      try {
        const res = await apiPost<ConnectResponse>(
          `/workspaces/${selectedId}/social-accounts/${provider}/connect`,
          {},
        );
        if (res.connected) {
          toast("success", `${res.provider} connected.`);
          await load();
          return;
        }
        if (res.authorization_url) {
          // Full redirect to the provider — the OAuth flow continues
          // there and lands back here via the callback.
          window.location.href = res.authorization_url;
          return;
        }
        toast("error", "The connection did not return a way to continue.");
      } catch (err) {
        if (err instanceof ApiError && err.status === 401) return;
        toast(
          "error",
          err instanceof Error ? err.message : "Could not start the connection.",
        );
      } finally {
        setConnectingProvider(null);
      }
    },
    [selectedId, connectingProvider, toast, load],
  );

  const disconnect = useCallback(
    async (account: SocialAccount) => {
      if (!selectedId || disconnectingAccountId) return;
      setDisconnectingAccountId(account.id);
      try {
        await apiPost<{ status: string }>(
          `/workspaces/${selectedId}/social-accounts/${account.id}/disconnect`,
          {},
        );
        setArmedDisconnectId(null);
        toast("success", `${account.name} disconnected.`);
        await load();
      } catch (err) {
        if (err instanceof ApiError && err.status === 401) return;
        toast(
          "error",
          err instanceof Error ? err.message : "Could not disconnect the account.",
        );
      } finally {
        setDisconnectingAccountId(null);
      }
    },
    [selectedId, disconnectingAccountId, toast, load],
  );

  const refresh = useCallback(
    async (account: SocialAccount) => {
      if (!selectedId || refreshingAccountId) return;
      setRefreshingAccountId(account.id);
      try {
        const res = await apiPost<{ account: SocialAccount }>(
          `/workspaces/${selectedId}/social-accounts/${account.id}/refresh`,
          {},
        );
        toast(
          "success",
          res.account.status === "connected"
            ? `${res.account.name} token is healthy.`
            : `${res.account.name} token status: ${res.account.status}.`,
        );
        await load();
      } catch (err) {
        if (err instanceof ApiError && err.status === 401) return;
        toast(
          "error",
          err instanceof Error ? err.message : "Could not refresh the token.",
        );
      } finally {
        setRefreshingAccountId(null);
      }
    },
    [selectedId, refreshingAccountId, toast, load],
  );

  if (!user) {
    return (
      <div className="py-8 text-center">
        <p className="text-sm font-bold text-plum-mid">Checking your login…</p>
      </div>
    );
  }

  const accountsLimit = connectedAccountsLimit(subscription?.entitlements);
  const limit = social?.limit ?? null;
  const limitReached =
    limit !== null &&
    limit.limit !== null &&
    limit.connected_count >= limit.limit;
  const connectingAllowed = limit?.allowed !== false;

  // Providers in API order; any static network the API did not list
  // renders as not configured rather than disappearing.
  const entries: SocialProviderEntry[] = social
    ? [
        ...social.providers,
        ...FALLBACK_ORDER.filter(
          (key) =>
            key !== "test" &&
            !social.providers.some((p) => p.provider === key),
        ).map(
          (key): SocialProviderEntry => ({
            provider: key,
            label:
              key === "x"
                ? "X"
                : key.charAt(0).toUpperCase() + key.slice(1),
            configured: false,
            accounts: [],
          }),
        ),
      ]
    : [];

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          Social accounts
        </h1>
        <p className="mt-2 max-w-2xl text-sm font-bold text-plum-mid">
          Connect your social profiles once, then publish and schedule
          from one place
          {selected ? ` for ${selected.name}` : ""}.
        </p>
        {!loading && accountsLimit !== null && (
          <p className="mt-2 text-sm font-bold text-plum-dark">
            Your plan includes up to {accountsLimit} connected{" "}
            {accountsLimit === 1 ? "account" : "accounts"}.
          </p>
        )}
        {!loading && limit && limit.allowed && (
          <p className="mt-1 text-sm font-bold text-plum-mid">
            {limit.connected_count} of{" "}
            {limit.limit === null
              ? "unlimited"
              : limit.limit}{" "}
            connected accounts used.
          </p>
        )}
      </header>

      {!wsLoading && workspaces.length === 0 && <CreateWorkspaceForm />}

      {!connectingAllowed && !loading && workspaces.length > 0 && (
        <p className="rounded-[20px] bg-lilac-deep/70 px-5 py-4 text-sm font-bold text-plum-dark" role="alert">
          Connecting needs an active subscription or trial — start a trial
          or pick a plan on the{" "}
          <Link href="/app/billing/plans" className="font-bold text-purple underline">
            billing page
          </Link>
          , then come back here to connect.
        </p>
      )}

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
        !error && (
          <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {entries.map((entry) => (
              <NetworkCard
                key={entry.provider}
                entry={entry}
                limit={limit?.limit ?? null}
                limitReached={limitReached}
                connectingAllowed={connectingAllowed}
                connectingProvider={connectingProvider}
                refreshingAccountId={refreshingAccountId}
                disconnectingAccountId={disconnectingAccountId}
                armedDisconnectId={armedDisconnectId}
                onConnect={(provider) => void connect(provider)}
                onDisconnect={(account) => void disconnect(account)}
                onArmDisconnect={setArmedDisconnectId}
                onRefresh={(account) => void refresh(account)}
              />
            ))}
          </div>
        )
      )}

      <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
        <h2 className="text-xl font-extrabold text-plum-dark">
          What connecting does
        </h2>
        <ul className="mt-3 list-disc space-y-1.5 pl-5 text-sm font-medium text-plum-mid">
          <li>
            Publish and schedule posts to every connected network from one
            place — no more switching between apps.
          </li>
          <li>
            Tokens are stored encrypted server-side and refreshed
            automatically; if a token expires or a network revokes access,
            this page flags the account so you can reconnect it.
          </li>
          <li>
            Each network connects through its official OAuth flow, so you
            approve access on the network&apos;s own site — Socirova never
            sees your password.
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

export default function AccountsPage() {
  return (
    <Suspense
      fallback={
        <div className="py-8 text-center">
          <p className="text-sm font-bold text-plum-mid">Loading accounts…</p>
        </div>
      }
    >
      <AccountsContent />
    </Suspense>
  );
}
