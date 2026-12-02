"use client";

import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import Link from "next/link";
import {
  ApiError,
  apiDelete,
  apiGet,
  apiPost,
  apiUpload,
  type AiGeneration,
  type AiLength,
  type AiTone,
  type CreatePostInput,
  type MediaUpload,
  type Post,
  type PostsResponse,
  type SocialAccount,
  type SocialAccountsResponse,
  type Subscription,
  type SubscriptionResponse,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import {
  formatDateTime,
  hasActiveSubscription,
  postStatusPillClass,
} from "@/lib/entitlements";
import { useToast } from "@/lib/toast";
import { startTrialForWorkspace } from "@/lib/trial";
import { useWorkspaces } from "@/lib/useWorkspaces";
import CreateWorkspaceForm from "@/components/CreateWorkspaceForm";
import SubscriptionBlocker from "@/components/SubscriptionBlocker";

/**
 * Content & scheduling (Module 10, docs 6.1/6.2/7.2) — the real
 * composer. Write text (optionally AI-generated), attach one image,
 * pick connected Facebook / test accounts, then post now or schedule.
 * Everything comes from the API: the account list, the posts list, the
 * AI text. Nothing is invented — an empty account list or post list
 * renders as an honest empty state.
 *
 * Slice 1 only publishes to Facebook (and the dev-only test provider).
 * Other connected networks render disabled with "Publishing coming
 * soon" — OAuth for them exists (Module 9), publishing does not yet.
 * Only one image is published for now: the backend publishes the
 * first attached image, so the UI only ever lets one be attached.
 */

/**
 * Human message for an API failure. Laravel validation 422s (entitlement
 * limits, "not configured", bad state) carry the real message inside
 * `errors`, while top-level `message` is just "The given data was
 * invalid." — so prefer the first field error, without its field prefix.
 */
function apiErrorMessage(err: unknown, fallback: string): string {
  if (err instanceof ApiError) {
    const lines = err.fieldErrorLines();
    if (lines.length > 0) {
      const first = lines[0];
      const colon = first.indexOf(": ");
      return colon >= 0 ? first.slice(colon + 2) : first;
    }
    return err.message;
  }
  return err instanceof Error ? err.message : fallback;
}

const btnDark =
  "inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50";
const btnLight =
  "inline-flex min-h-11 items-center justify-center rounded-full bg-white px-5 py-2.5 text-sm font-bold text-plum-dark shadow-sm transition hover:bg-lilac-deep";

const MAX_TEXT = 5000;
const MAX_IMAGE_BYTES = 10 * 1024 * 1024;
/** Providers the Module 10 publisher can actually post to. */
const PUBLISHABLE_PROVIDERS = ["facebook", "test"];
const TEXT_EXCERPT = 200;

/* ------------------------------------------------------------------ */
/* Timezone helpers — the schedule input is a wall time in the         */
/* workspace timezone, and scheduled_at is sent as an ISO string WITH */
/* the workspace offset, so the API can convert it to UTC. The        */
/* browser's own timezone is never assumed.                           */
/* ------------------------------------------------------------------ */

/** Offset of `timeZone` from UTC, in minutes, at the given instant. */
function offsetMinutesAt(timeZone: string, instant: Date): number {
  const dtf = new Intl.DateTimeFormat("en-US", {
    timeZone,
    hour12: false,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
  });
  const parts = Object.fromEntries(
    dtf
      .formatToParts(instant)
      .filter((p) => p.type !== "literal")
      .map((p) => [p.type, Number(p.value)]),
  );
  const asUTC = Date.UTC(
    parts.year,
    parts.month - 1,
    parts.day,
    parts.hour % 24,
    parts.minute,
    parts.second,
  );
  return (asUTC - instant.getTime()) / 60000;
}

function offsetLabel(offsetMinutes: number): string {
  const sign = offsetMinutes >= 0 ? "+" : "-";
  const abs = Math.abs(offsetMinutes);
  const hh = String(Math.floor(abs / 60)).padStart(2, "0");
  const mm = String(abs % 60).padStart(2, "0");
  return `${sign}${hh}:${mm}`;
}

/** "YYYY-MM-DDTHH:MM" wall time in `timeZone`, for datetime-local. */
function toDatetimeLocalValue(date: Date, timeZone: string): string {
  const dtf = new Intl.DateTimeFormat("en-US", {
    timeZone,
    hourCycle: "h23",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
  });
  const parts = Object.fromEntries(
    dtf
      .formatToParts(date)
      .filter((p) => p.type !== "literal")
      .map((p) => [p.type, p.value]),
  );
  return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

/**
 * Convert a datetime-local value (a wall time in `timeZone`) to an ISO
 * string carrying the workspace offset, e.g. 2026-12-01T15:30:00+06:00.
 * Returns null for an unparseable value.
 */
function wallTimeToIsoWithOffset(
  value: string,
  timeZone: string,
): string | null {
  const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(value);
  if (!m) return null;
  const [, y, mo, d, h, mi] = m.map(Number);
  const wallAsUTC = Date.UTC(y, mo - 1, d, h, mi);
  // Two passes: the offset at the wall time, then re-checked at the
  // resulting instant (covers a DST change between the two).
  let offset = offsetMinutesAt(timeZone, new Date(wallAsUTC));
  const utcMs = wallAsUTC - offset * 60000;
  offset = offsetMinutesAt(timeZone, new Date(utcMs));
  const pad = (n: number) => String(n).padStart(2, "0");
  return `${y}-${pad(mo)}-${pad(d)}T${pad(h)}:${pad(mi)}:00${offsetLabel(offset)}`;
}

/** Format an ISO instant in the workspace timezone. */
function formatInTimezone(iso: string | null | undefined, timeZone: string): string {
  if (!iso) return "—";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  try {
    return d.toLocaleString("en-GB", {
      timeZone,
      day: "numeric",
      month: "short",
      year: "numeric",
      hour: "2-digit",
      minute: "2-digit",
    });
  } catch {
    return formatDateTime(iso);
  }
}

function excerpt(text: string | null): string {
  if (!text || !text.trim()) return "";
  return text.length > TEXT_EXCERPT
    ? `${text.slice(0, TEXT_EXCERPT)}…`
    : text;
}

/* ------------------------------------------------------------------ */
/* Post card                                                           */
/* ------------------------------------------------------------------ */

function PostCard({
  post,
  timeZone,
  busy,
  armedDelete,
  onArmDelete,
  onRetry,
  onCancel,
  onDelete,
}: {
  post: Post;
  timeZone: string;
  busy: boolean;
  armedDelete: boolean;
  onArmDelete: (id: number | null) => void;
  onRetry: (post: Post) => void;
  onCancel: (post: Post) => void;
  onDelete: (post: Post) => void;
}) {
  const thumb = post.media[0] ?? null;
  const text = excerpt(post.text);
  const failedTargets = post.targets.filter((t) => t.status === "failed");
  const liveTargets = post.targets.filter((t) => t.provider_post_url);
  const timeLabel =
    post.status === "scheduled" && post.scheduled_at
      ? `Scheduled ${formatInTimezone(post.scheduled_at, timeZone)}`
      : post.published_at
        ? `Published ${formatInTimezone(post.published_at, timeZone)}`
        : `Created ${formatInTimezone(post.created_at, timeZone)}`;
  const canRetry = post.status === "failed" || post.status === "partial";
  const canCancel = post.status === "scheduled";
  const canDelete =
    post.status === "draft" ||
    post.status === "scheduled" ||
    post.status === "failed";

  return (
    <article className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
      <div className="flex items-start gap-4">
        {thumb && (
          // Plain <img>: the thumbnail is a remote URL the API returned.
          <img
            src={thumb.url}
            alt=""
            className="h-16 w-16 shrink-0 rounded-2xl object-cover"
          />
        )}
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <span
              className={`rounded-full px-3 py-1 text-xs font-extrabold ${postStatusPillClass(post.status)}`}
            >
              {post.status}
            </span>
            <span className="text-xs font-bold text-plum-mid">{timeLabel}</span>
          </div>
          <p className="mt-2 text-sm font-medium whitespace-pre-wrap text-plum-dark">
            {text || "Image post — no text."}
          </p>
          {post.targets.length > 0 && (
            <p className="mt-2 flex flex-wrap gap-2">
              {post.targets.map((t) => (
                <span
                  key={t.id}
                  className="rounded-full bg-lilac px-3 py-1 text-xs font-extrabold text-plum-dark"
                >
                  {t.provider} · {t.account_name} · {t.status}
                </span>
              ))}
            </p>
          )}
          {liveTargets.length > 0 && (
            <p className="mt-2 flex flex-wrap gap-3">
              {liveTargets.map((t) => (
                <a
                  key={t.id}
                  href={t.provider_post_url ?? undefined}
                  target="_blank"
                  rel="noreferrer"
                  className="text-sm font-bold text-purple underline"
                >
                  View live post on {t.provider} ↗
                </a>
              ))}
            </p>
          )}
          {post.error && (
            <p className="mt-3 rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700" role="alert">
              {post.error}
            </p>
          )}
          {failedTargets.length > 0 && (
            <ul className="mt-3 space-y-1.5">
              {failedTargets.map((t) => (
                <li key={t.id} className="text-sm font-medium text-plum-mid">
                  <span className="font-bold text-plum-dark">
                    {t.provider} · {t.account_name}
                  </span>
                  {t.error ? `: ${t.error}` : " — publishing failed."}
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>

      {(canRetry || canCancel || canDelete) && (
        <div className="mt-4 flex flex-wrap gap-2">
          {canRetry && (
            <button
              type="button"
              disabled={busy}
              onClick={() => onRetry(post)}
              className={btnDark}
            >
              {busy ? "Working…" : "Retry failed targets"}
            </button>
          )}
          {canCancel && (
            <button
              type="button"
              disabled={busy}
              onClick={() => onCancel(post)}
              className={btnLight}
            >
              {busy ? "Working…" : "Cancel schedule"}
            </button>
          )}
          {canDelete &&
            (armedDelete ? (
              <>
                <button
                  type="button"
                  disabled={busy}
                  onClick={() => onDelete(post)}
                  className="inline-flex min-h-11 items-center justify-center rounded-full bg-red-700 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-red-800 disabled:opacity-50"
                >
                  {busy ? "Deleting…" : "Sure? Delete"}
                </button>
                <button
                  type="button"
                  disabled={busy}
                  onClick={() => onArmDelete(null)}
                  className={btnLight}
                >
                  Keep it
                </button>
              </>
            ) : (
              <button
                type="button"
                disabled={busy}
                onClick={() => onArmDelete(post.id)}
                className={btnLight}
              >
                Delete
              </button>
            ))}
        </div>
      )}
    </article>
  );
}

/* ------------------------------------------------------------------ */
/* Page                                                                */
/* ------------------------------------------------------------------ */

export default function ContentPage() {
  const user = useRequireLogin();
  const { toast } = useToast();
  const {
    workspaces,
    selectedId,
    selected,
    loading: wsLoading,
  } = useWorkspaces();

  const [social, setSocial] = useState<SocialAccountsResponse | null>(null);
  const [accountsLoading, setAccountsLoading] = useState(true);
  const [accountsError, setAccountsError] = useState<string | null>(null);

  const [posts, setPosts] = useState<Post[]>([]);
  const [postsPage, setPostsPage] = useState(1);
  const [postsLastPage, setPostsLastPage] = useState(1);
  const [postsTotal, setPostsTotal] = useState(0);
  const [postsLoading, setPostsLoading] = useState(true);
  const [postsError, setPostsError] = useState<string | null>(null);

  // Composer state
  const [text, setText] = useState("");
  const [selectedAccountIds, setSelectedAccountIds] = useState<number[]>([]);
  const [media, setMedia] = useState<MediaUpload | null>(null);
  const [uploading, setUploading] = useState(false);
  const [scheduledAt, setScheduledAt] = useState("");
  const [posting, setPosting] = useState(false);

  // AI panel state
  const [aiPrompt, setAiPrompt] = useState("");
  const [aiTone, setAiTone] = useState<AiTone>("friendly");
  const [aiLength, setAiLength] = useState<AiLength>("medium");
  const [aiBusy, setAiBusy] = useState(false);
  /** True once a stub/test generation has been used — never present stub output as real AI. */
  const [aiIsTest, setAiIsTest] = useState(false);

  // Subscription gate (Module 11 Phase 1): the composer is offered
  // only when the selected workspace has an active subscription or
  // trial — the API would answer 422 after the user typed a post, so
  // the blocker card replaces the composer instead. The posts list
  // below stays visible either way: it is read-only history.
  const [subscription, setSubscription] = useState<Subscription | null>(
    null,
  );
  const [trialAvailable, setTrialAvailable] = useState(false);
  const [trialBusy, setTrialBusy] = useState(false);
  const [subLoaded, setSubLoaded] = useState(false);

  const [actionBusyId, setActionBusyId] = useState<number | null>(null);
  const [armedDeleteId, setArmedDeleteId] = useState<number | null>(null);
  const fileInputRef = useRef<HTMLInputElement | null>(null);

  const timeZone = selected?.timezone || "UTC";

  const loadAccounts = useCallback(async () => {
    if (!user || !selectedId) {
      setAccountsLoading(false);
      return;
    }
    setAccountsLoading(true);
    setAccountsError(null);
    try {
      const res = await apiGet<SocialAccountsResponse>(
        `/workspaces/${selectedId}/social-accounts`,
      );
      setSocial(res);
      // Drop selections that no longer exist (e.g. after a workspace switch).
      setSelectedAccountIds((prev) =>
        prev.filter((id) =>
          res.providers.some((p) => p.accounts.some((a) => a.id === id)),
        ),
      );
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      const message =
        apiErrorMessage(err, "Could not load social accounts.");
      setAccountsError(message);
      toast("error", message);
    } finally {
      setAccountsLoading(false);
    }
  }, [user, selectedId, toast]);

  const loadPosts = useCallback(
    async (page = 1, append = false) => {
      if (!user || !selectedId) {
        setPostsLoading(false);
        return;
      }
      setPostsLoading(true);
      setPostsError(null);
      try {
        const res = await apiGet<PostsResponse>(
          `/workspaces/${selectedId}/content/posts?page=${page}`,
        );
        setPosts((prev) => (append ? [...prev, ...res.posts.data] : res.posts.data));
        setPostsPage(res.posts.current_page);
        setPostsLastPage(res.posts.last_page);
        setPostsTotal(res.posts.total);
      } catch (err) {
        if (err instanceof ApiError && err.status === 401) return;
        const message =
          apiErrorMessage(err, "Could not load your posts.");
        setPostsError(message);
      } finally {
        setPostsLoading(false);
      }
    },
    [user, selectedId],
  );

  useEffect(() => {
    void loadAccounts();
  }, [loadAccounts]);

  useEffect(() => {
    void loadPosts(1, false);
  }, [loadPosts]);

  const loadSubscription = useCallback(async () => {
    if (!user || !selectedId) {
      setSubLoaded(false);
      return;
    }
    try {
      const res = await apiGet<SubscriptionResponse>(
        `/workspaces/${selectedId}/billing/subscription`,
      );
      setSubscription(res.data);
      setTrialAvailable(res.trial_available);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      setSubscription(null);
      setTrialAvailable(false);
    } finally {
      setSubLoaded(true);
    }
  }, [user, selectedId]);

  useEffect(() => {
    void loadSubscription();
  }, [loadSubscription]);

  async function startTrial() {
    if (!selectedId) return;
    setTrialBusy(true);
    try {
      const res = await startTrialForWorkspace(selectedId);
      setSubscription(res.data);
      setTrialAvailable(false);
      toast(
        "success",
        `Trial started${res.data?.plan ? ` on ${res.data.plan.name}` : ""}.`,
      );
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      toast(
        "error",
        err instanceof Error ? err.message : "Could not start the trial.",
      );
    } finally {
      setTrialBusy(false);
    }
  }

  const allAccounts: { account: SocialAccount; provider: string }[] =
    useMemo(
      () =>
        (social?.providers ?? []).flatMap((p) =>
          p.accounts.map((account) => ({ account, provider: p.provider })),
        ),
      [social],
    );

  const publishable = allAccounts.filter(
    ({ account, provider }) =>
      PUBLISHABLE_PROVIDERS.includes(provider) && account.status === "connected",
  );

  function accountNote(provider: string, account: SocialAccount): string | null {
    if (!PUBLISHABLE_PROVIDERS.includes(provider)) {
      return "Publishing coming soon";
    }
    if (account.status === "expired") {
      return "Token expired — reconnect on the accounts page";
    }
    if (account.status === "error") {
      return "Needs attention — check the accounts page";
    }
    return null;
  }

  function toggleAccount(id: number) {
    setSelectedAccountIds((prev) =>
      prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id],
    );
  }

  const hasContent = text.trim().length > 0 || media !== null;
  const hasAccounts = selectedAccountIds.length > 0;
  const minSchedule = toDatetimeLocalValue(
    new Date(Date.now() + 5 * 60 * 1000),
    timeZone,
  );
  const scheduleValid =
    scheduledAt.length > 0 && scheduledAt >= minSchedule;
  const disabledReason = !hasContent
    ? "Write some text or attach an image first."
    : !hasAccounts
      ? "Pick at least one account to publish to."
      : null;

  async function onFileChange(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    if (!file || !selectedId) return;
    if (!file.type.startsWith("image/")) {
      toast("error", "Only images can be attached (JPEG, PNG, WebP or GIF).");
      e.target.value = "";
      return;
    }
    if (file.size > MAX_IMAGE_BYTES) {
      toast("error", "That image is over 10 MB — pick a smaller one.");
      e.target.value = "";
      return;
    }
    setUploading(true);
    try {
      const uploaded = await apiUpload<MediaUpload>(
        `/workspaces/${selectedId}/content/media`,
        file,
      );
      setMedia(uploaded);
      toast("success", "Image uploaded.");
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      toast(
        "error",
        apiErrorMessage(err, "Could not upload the image."),
      );
    } finally {
      setUploading(false);
      e.target.value = "";
    }
  }

  async function generateText() {
    if (!selectedId || !aiPrompt.trim() || aiBusy) return;
    setAiBusy(true);
    try {
      const res = await apiPost<AiGeneration>(
        `/workspaces/${selectedId}/ai/generate-text`,
        { prompt: aiPrompt.trim(), tone: aiTone, length: aiLength },
      );
      setText(res.text);
      setAiIsTest(res.provider === "stub" || res.is_test);
      toast(
        "success",
        res.provider === "stub" || res.is_test
          ? "Test AI caption generated — edit it before posting."
          : "Caption generated — edit it before posting.",
      );
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      toast(
        "error",
        apiErrorMessage(err, "Could not generate text."),
      );
    } finally {
      setAiBusy(false);
    }
  }

  function resetComposer() {
    setText("");
    setMedia(null);
    setScheduledAt("");
    setSelectedAccountIds([]);
  }

  async function createPost(scheduledAtIso: string | null): Promise<Post> {
    if (!selectedId) throw new Error("No workspace selected.");
    const body: CreatePostInput = {
      text: text.trim() || null,
      media: media ? [media.path] : [],
      social_account_ids: selectedAccountIds.map(String),
    };
    if (scheduledAtIso) body.scheduled_at = scheduledAtIso;
    // The API wraps the post: data = { post } (ApiResponse envelope).
    const res = await apiPost<{ post: Post }>(
      `/workspaces/${selectedId}/content/posts`,
      body,
    );
    return res.post;
  }

  async function postNow() {
    if (!selectedId || posting || disabledReason) return;
    setPosting(true);
    try {
      const post = await createPost(null);
      try {
        await apiPost<unknown>(
          `/workspaces/${selectedId}/content/posts/${post.id}/publish-now`,
          {},
        );
        toast("success", "Post created and publishing started.");
      } catch (err) {
        // The post exists (as a draft/failed post) — say so, don't hide it.
        toast(
          "error",
          err instanceof Error
            ? `Post created, but publishing failed: ${apiErrorMessage(err, "publishing failed")}`
            : "Post created, but publishing failed.",
        );
      }
      resetComposer();
      await loadPosts(1, false);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      toast(
        "error",
        apiErrorMessage(err, "Could not create the post."),
      );
    } finally {
      setPosting(false);
    }
  }

  async function schedulePost() {
    if (!selectedId || posting || disabledReason) return;
    if (!scheduleValid) {
      toast("error", "Pick a time at least 5 minutes from now.");
      return;
    }
    const iso = wallTimeToIsoWithOffset(scheduledAt, timeZone);
    if (!iso) {
      toast("error", "That schedule time is not valid.");
      return;
    }
    setPosting(true);
    try {
      await createPost(iso);
      toast(
        "success",
        `Post scheduled for ${formatInTimezone(iso, timeZone)} (${timeZone}).`,
      );
      resetComposer();
      await loadPosts(1, false);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      toast(
        "error",
        apiErrorMessage(err, "Could not schedule the post."),
      );
    } finally {
      setPosting(false);
    }
  }

  async function runPostAction(
    post: Post,
    action: "retry" | "cancel" | "delete",
  ) {
    if (!selectedId || actionBusyId !== null) return;
    setActionBusyId(post.id);
    try {
      if (action === "retry") {
        await apiPost<unknown>(
          `/workspaces/${selectedId}/content/posts/${post.id}/retry`,
          {},
        );
        toast("success", "Retrying the failed targets.");
      } else if (action === "cancel") {
        await apiPost<unknown>(
          `/workspaces/${selectedId}/content/posts/${post.id}/cancel`,
          {},
        );
        toast("success", "Schedule cancelled.");
      } else {
        await apiDelete<unknown>(
          `/workspaces/${selectedId}/content/posts/${post.id}`,
        );
        setArmedDeleteId(null);
        toast("success", "Post deleted.");
      }
      await loadPosts(1, false);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      toast(
        "error",
        apiErrorMessage(err, "That did not work — try again."),
      );
    } finally {
      setActionBusyId(null);
    }
  }

  if (!user) {
    return (
      <div className="py-8 text-center">
        <p className="text-sm font-bold text-plum-mid">Checking your login…</p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          Content &amp; scheduling
        </h1>
        <p className="mt-2 max-w-2xl text-sm font-bold text-plum-mid">
          Write a post, attach an image, pick your accounts — then post it
          now or schedule it
          {selected ? ` for ${selected.name}` : ""}.
        </p>
      </header>

      {!wsLoading && workspaces.length === 0 && <CreateWorkspaceForm />}

      {accountsError && (
        <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7" role="alert">
          <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
            {accountsError}
          </p>
          <button type="button" onClick={() => void loadAccounts()} className={`${btnDark} mt-4`}>
            Try again
          </button>
        </section>
      )}

      {/* Composer — gated on an active subscription/trial (Module 11
          Phase 1): without one the blocker card names the workspace
          instead of letting the user type a post and fail after. */}
      {selectedId && !subLoaded ? (
        <p className="text-sm font-bold text-plum-mid">
          Checking your subscription…
        </p>
      ) : selectedId && !hasActiveSubscription(subscription) ? (
        <SubscriptionBlocker
          workspaceName={selected?.name ?? "This workspace"}
          contextLabel="write posts"
          trialAvailable={trialAvailable}
          trialBusy={trialBusy}
          onStartTrial={() => void startTrial()}
        />
      ) : (
        <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
          <h2 className="text-xl font-extrabold text-plum-dark">New post</h2>

        <label className="mt-4 block text-sm font-bold text-plum-dark">
          <span>What do you want to say?</span>
          <textarea
            value={text}
            onChange={(e) => setText(e.target.value.slice(0, MAX_TEXT))}
            rows={6}
            maxLength={MAX_TEXT}
            placeholder="Write your post here — or generate a caption with AI below, then edit it."
            className="mt-1.5 w-full rounded-2xl border border-purple/30 bg-white px-4 py-3 text-sm font-medium text-plum outline-none focus:border-purple focus:ring-2 focus:ring-lavender"
          />
        </label>
        <p className="mt-1 text-right text-xs font-bold text-plum-mid">
          {text.length} / {MAX_TEXT} characters
        </p>

        {/* AI panel */}
        <div className="mt-5 rounded-2xl bg-lilac/60 p-4">
          <div className="flex flex-wrap items-center gap-2">
            <h3 className="text-base font-extrabold text-plum-dark">
              AI caption
            </h3>
            {aiIsTest && (
              <span className="rounded-full bg-amber-400 px-3 py-1 text-xs font-extrabold text-plum-dark">
                AI (test mode)
              </span>
            )}
          </div>
          <p className="mt-1 text-sm font-medium text-plum-mid">
            Describe the post and the AI writes a first draft — you can edit
            anything it writes before posting.
          </p>
          <label className="mt-3 block text-sm font-bold text-plum-dark">
            <span>Prompt</span>
            <input
              type="text"
              value={aiPrompt}
              onChange={(e) => setAiPrompt(e.target.value)}
              placeholder="e.g. Announce our summer sale on handmade candles"
              className="mt-1.5 w-full rounded-2xl border border-purple/30 bg-white px-4 py-3 text-sm font-medium text-plum outline-none focus:border-purple focus:ring-2 focus:ring-lavender"
            />
          </label>
          <div className="mt-3 grid gap-3 sm:grid-cols-2">
            <label className="block text-sm font-bold text-plum-dark">
              <span>Tone</span>
              <select
                value={aiTone}
                onChange={(e) => setAiTone(e.target.value as AiTone)}
                className="mt-1.5 w-full rounded-2xl border border-purple/30 bg-white px-4 py-3 text-sm font-medium text-plum outline-none focus:border-purple focus:ring-2 focus:ring-lavender"
              >
                <option value="friendly">Friendly</option>
                <option value="professional">Professional</option>
                <option value="playful">Playful</option>
              </select>
            </label>
            <label className="block text-sm font-bold text-plum-dark">
              <span>Length</span>
              <select
                value={aiLength}
                onChange={(e) => setAiLength(e.target.value as AiLength)}
                className="mt-1.5 w-full rounded-2xl border border-purple/30 bg-white px-4 py-3 text-sm font-medium text-plum outline-none focus:border-purple focus:ring-2 focus:ring-lavender"
              >
                <option value="short">Short</option>
                <option value="medium">Medium</option>
              </select>
            </label>
          </div>
          <button
            type="button"
            disabled={aiBusy || !aiPrompt.trim() || !selectedId}
            onClick={() => void generateText()}
            className={`${btnDark} mt-3`}
          >
            {aiBusy ? "Generating…" : "Generate caption"}
          </button>
        </div>

        {/* Media */}
        <div className="mt-5">
          <h3 className="text-base font-extrabold text-plum-dark">Image</h3>
          <p className="mt-1 text-sm font-medium text-plum-mid">
            1 image for now — JPEG, PNG, WebP or GIF, up to 10 MB.
          </p>
          {media ? (
            <div className="mt-3 flex items-start gap-3 rounded-2xl bg-lilac/60 p-4">
              <img
                src={media.url}
                alt={media.filename}
                className="h-16 w-16 shrink-0 rounded-2xl object-cover"
              />
              <p className="min-w-0 flex-1 truncate text-sm font-bold text-plum-dark">
                {media.filename}
              </p>
              <button
                type="button"
                onClick={() => setMedia(null)}
                className={btnLight}
              >
                Remove
              </button>
            </div>
          ) : (
            <div className="mt-3">
              <input
                ref={fileInputRef}
                type="file"
                accept="image/*"
                className="hidden"
                onChange={(e) => void onFileChange(e)}
              />
              <button
                type="button"
                disabled={uploading || !selectedId}
                onClick={() => fileInputRef.current?.click()}
                className={btnLight}
              >
                {uploading ? "Uploading…" : "Attach an image"}
              </button>
            </div>
          )}
        </div>

        {/* Accounts */}
        <div className="mt-5">
          <h3 className="text-base font-extrabold text-plum-dark">
            Publish to
          </h3>
          {accountsLoading ? (
            <div className="mt-3 animate-pulse space-y-2">
              <div className="h-12 rounded-2xl bg-mist" />
              <div className="h-12 rounded-2xl bg-mist" />
            </div>
          ) : allAccounts.length === 0 ? (
            <p className="mt-2 text-sm font-medium text-plum-mid">
              No social accounts connected yet —{" "}
              <Link href="/app/accounts" className="font-bold text-purple underline">
                connect one first
              </Link>
              , then come back here to publish.
            </p>
          ) : (
            <ul className="mt-3 space-y-2">
              {allAccounts.map(({ account, provider }) => {
                const note = accountNote(provider, account);
                const disabled = note !== null;
                const checked = selectedAccountIds.includes(account.id);
                return (
                  <li key={account.id}>
                    <label
                      className={`flex items-center gap-3 rounded-2xl px-4 py-3 ${
                        disabled ? "bg-mist/60" : "cursor-pointer bg-lilac/60"
                      }`}
                    >
                      <input
                        type="checkbox"
                        disabled={disabled}
                        checked={checked}
                        onChange={() => toggleAccount(account.id)}
                        className="h-5 w-5 shrink-0 accent-[#422948]"
                      />
                      {account.avatar_url ? (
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
                      <span className="min-w-0 flex-1">
                        <span className="block truncate text-sm font-extrabold text-plum-dark">
                          {account.name}
                          {account.is_test && (
                            <span className="ml-2 rounded-full bg-amber-400 px-2 py-0.5 text-xs font-extrabold text-plum-dark">
                              TEST
                            </span>
                          )}
                        </span>
                        <span className="block truncate text-xs font-medium text-plum-mid">
                          {provider}
                          {account.username ? ` · @${account.username}` : ""}
                          {note ? ` · ${note}` : ""}
                        </span>
                      </span>
                    </label>
                  </li>
                );
              })}
            </ul>
          )}
          {publishable.length === 0 && allAccounts.length > 0 && (
            <p className="mt-2 text-sm font-medium text-plum-mid">
              None of your connected accounts can publish yet — connect a
              Facebook Page (or use the test provider) on the{" "}
              <Link href="/app/accounts" className="font-bold text-purple underline">
                accounts page
              </Link>
              .
            </p>
          )}
        </div>

        {/* Schedule + actions */}
        <div className="mt-5">
          <label className="block text-sm font-bold text-plum-dark">
            <span>Schedule for (optional — {timeZone})</span>
            <input
              type="datetime-local"
              value={scheduledAt}
              min={minSchedule}
              onChange={(e) => setScheduledAt(e.target.value)}
              className="mt-1.5 w-full rounded-2xl border border-purple/30 bg-white px-4 py-3 text-sm font-medium text-plum outline-none focus:border-purple focus:ring-2 focus:ring-lavender sm:w-auto"
            />
          </label>
          {scheduledAt && !scheduleValid && (
            <p className="mt-1 text-sm font-bold text-red-700" role="alert">
              Pick a time at least 5 minutes from now.
            </p>
          )}
        </div>

        <div className="mt-5 flex flex-wrap gap-2">
          <button
            type="button"
            disabled={posting || disabledReason !== null || !selectedId}
            onClick={() => void postNow()}
            className={btnDark}
          >
            {posting ? "Posting…" : "Post now"}
          </button>
          <button
            type="button"
            disabled={
              posting || disabledReason !== null || !scheduleValid || !selectedId
            }
            onClick={() => void schedulePost()}
            className={btnLight}
          >
            {posting ? "Scheduling…" : "Schedule"}
          </button>
        </div>
        {disabledReason && (
          <p className="mt-2 text-sm font-bold text-plum-mid">{disabledReason}</p>
        )}
        </section>
      )}

      {/* Posts list */}
      <section>
        <h2 className="text-xl font-extrabold text-plum-dark">
          Your posts{postsTotal > 0 ? ` (${postsTotal})` : ""}
        </h2>
        {postsError && (
          <div className="mt-3 rounded-[24px] bg-white p-6 shadow-sm" role="alert">
            <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
              {postsError}
            </p>
            <button
              type="button"
              onClick={() => void loadPosts(1, false)}
              className={`${btnDark} mt-4`}
            >
              Try again
            </button>
          </div>
        )}
        {postsLoading && posts.length === 0 ? (
          <div className="mt-3 animate-pulse rounded-[24px] bg-white p-6 shadow-sm">
            <div className="h-5 w-48 rounded-full bg-mist" />
            <div className="mt-3 h-4 w-full rounded-full bg-mist" />
            <div className="mt-2 h-4 w-3/4 rounded-full bg-mist" />
          </div>
        ) : !postsError && posts.length === 0 ? (
          <p className="mt-3 rounded-[24px] bg-white p-6 text-sm font-medium text-plum-mid shadow-sm">
            No posts yet — write your first one above.
          </p>
        ) : (
          <div className="mt-3 space-y-5">
            {posts.map((post) => (
              <PostCard
                key={post.id}
                post={post}
                timeZone={timeZone}
                busy={actionBusyId !== null}
                armedDelete={armedDeleteId === post.id}
                onArmDelete={setArmedDeleteId}
                onRetry={(p) => void runPostAction(p, "retry")}
                onCancel={(p) => void runPostAction(p, "cancel")}
                onDelete={(p) => void runPostAction(p, "delete")}
              />
            ))}
            {postsPage < postsLastPage && (
              <div className="text-center">
                <button
                  type="button"
                  disabled={postsLoading}
                  onClick={() => void loadPosts(postsPage + 1, true)}
                  className={btnLight}
                >
                  {postsLoading ? "Loading…" : "Load more"}
                </button>
              </div>
            )}
          </div>
        )}
      </section>

      <p className="text-sm font-medium text-plum-mid">
        <Link href="/app/dashboard" className="font-bold text-purple underline">
          Back to dashboard
        </Link>
      </p>
    </div>
  );
}
