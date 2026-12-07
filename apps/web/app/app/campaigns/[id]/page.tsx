"use client";

import { useCallback, useEffect, useState } from "react";
import { useParams, useRouter } from "next/navigation";
import Link from "next/link";
import {
  ApiError,
  apiDelete,
  apiGet,
  apiPost,
  type Campaign,
  type CampaignDetailResponse,
  type Post,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import {
  campaignStatusPillClass,
  formatDate,
  postStatusPillClass,
} from "@/lib/entitlements";
import { useToast } from "@/lib/toast";
import { useWorkspaces } from "@/lib/useWorkspaces";

/**
 * Campaign detail (Module 11 Phase 1 + Phase 2 auto-scheduling): the
 * campaign header (subject, status pill, progress, interval, next
 * run, last_error, Generate when draft, Start auto / Stop, Delete)
 * and its generated posts, each with Approve / Reject / Regenerate
 * and — once approved — Publish now (the existing publish-now API,
 * which refuses unapproved campaign drafts server-side too).
 *
 * While a campaign is generating, the page polls every 5 seconds so
 * the drafts appear without a manual refresh; while it is active it
 * polls every 30 seconds so progress and the next-run time stay
 * fresh. Polling stops once the campaign leaves those states.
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

function statusLabel(status: Campaign["status"]): string {
  switch (status) {
    case "draft":
      return "Draft";
    case "generating":
      return "Generating";
    case "awaiting_approval":
      return "Awaiting approval";
    case "ready":
      return "Ready";
    case "active":
      return "Active";
    case "completed":
      return "Completed";
    case "stopped":
      return "Stopped";
  }
}

/**
 * How long until the campaign's next scheduled post, from an ISO
 * timestamp: "1h 20m", "45m", "2h", or "due now" when it is past.
 * Returns null when the timestamp is missing or unparseable.
 */
function formatNextRunGap(nextRunAt: string | null): string | null {
  if (!nextRunAt) return null;
  const ms = new Date(nextRunAt).getTime() - Date.now();
  if (Number.isNaN(ms)) return null;
  if (ms <= 0) return "due now";
  const hours = Math.floor(ms / 3_600_000);
  const minutes = Math.round((ms % 3_600_000) / 60_000);
  if (hours === 0) return `${minutes}m`;
  if (minutes === 0) return `${hours}h`;
  return `${hours}h ${minutes}m`;
}

export default function CampaignDetailPage() {
  const user = useRequireLogin();
  const { toast } = useToast();
  const router = useRouter();
  const params = useParams();
  const campaignId = Number(params.id);
  const { selectedId, loading: wsLoading } = useWorkspaces();

  const [campaign, setCampaign] = useState<Campaign | null>(null);
  const [posts, setPosts] = useState<Post[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [generateBusy, setGenerateBusy] = useState(false);
  const [autoBusy, setAutoBusy] = useState(false);
  const [armedDelete, setArmedDelete] = useState(false);
  const [deleteBusy, setDeleteBusy] = useState(false);
  const [busyPostId, setBusyPostId] = useState<number | null>(null);

  const load = useCallback(async () => {
    if (!user || !selectedId || !Number.isInteger(campaignId)) {
      setLoading(false);
      return;
    }
    try {
      const res = await apiGet<CampaignDetailResponse>(
        `/workspaces/${selectedId}/campaigns/${campaignId}`,
      );
      setCampaign(res.campaign);
      setPosts(res.posts);
      setError(null);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      setError(apiErrorMessage(err, "Could not load the campaign."));
    } finally {
      setLoading(false);
    }
  }, [user, selectedId, campaignId]);

  useEffect(() => {
    void load();
  }, [load]);

  // While the job is generating, poll so the drafts show up on their own.
  // While the campaign is active, poll more slowly so progress and the
  // next-run time stay fresh as posts go out.
  useEffect(() => {
    if (campaign?.status !== "generating" && campaign?.status !== "active") {
      return;
    }
    const timer = setInterval(
      () => void load(),
      campaign.status === "generating" ? 5000 : 30000,
    );
    return () => clearInterval(timer);
  }, [campaign?.status, load]);

  async function generate() {
    if (!selectedId || !campaign) return;
    setGenerateBusy(true);
    try {
      const res = await apiPost<{ campaign: Campaign }>(
        `/workspaces/${selectedId}/campaigns/${campaign.id}/generate`,
        {},
      );
      setCampaign(res.campaign);
      toast("success", "Generation started — drafts will appear here.");
    } catch (err) {
      toast("error", apiErrorMessage(err, "Could not start generation."));
    } finally {
      setGenerateBusy(false);
    }
  }

  async function startAuto() {
    if (!selectedId || !campaign) return;
    setAutoBusy(true);
    try {
      const res = await apiPost<{ campaign: Campaign }>(
        `/workspaces/${selectedId}/campaigns/${campaign.id}/start`,
        {},
      );
      setCampaign(res.campaign);
      toast("success", "Auto-publishing started — one fresh post per interval.");
      await load();
    } catch (err) {
      toast("error", apiErrorMessage(err, "Could not start the campaign."));
    } finally {
      setAutoBusy(false);
    }
  }

  async function stopAuto() {
    if (!selectedId || !campaign) return;
    setAutoBusy(true);
    try {
      const res = await apiPost<{ campaign: Campaign }>(
        `/workspaces/${selectedId}/campaigns/${campaign.id}/stop`,
        {},
      );
      setCampaign(res.campaign);
      toast("success", "Campaign stopped — no more posts will go out.");
      await load();
    } catch (err) {
      toast("error", apiErrorMessage(err, "Could not stop the campaign."));
    } finally {
      setAutoBusy(false);
    }
  }

  async function deleteCampaign() {
    if (!selectedId || !campaign) return;
    setDeleteBusy(true);
    try {
      await apiDelete(`/workspaces/${selectedId}/campaigns/${campaign.id}`);
      toast("success", "Campaign deleted.");
      router.push("/app/campaigns");
    } catch (err) {
      toast("error", apiErrorMessage(err, "Could not delete the campaign."));
    } finally {
      setDeleteBusy(false);
    }
  }

  async function postAction(post: Post, action: "approve" | "reject" | "regenerate") {
    if (!selectedId || !campaign) return;
    setBusyPostId(post.id);
    try {
      const res = await apiPost<{ post: Post }>(
        `/workspaces/${selectedId}/campaigns/${campaign.id}/posts/${post.id}/${action}`,
        {},
      );
      if (action === "reject") {
        setPosts((prev) => prev.filter((p) => p.id !== post.id));
        toast("success", "Post rejected and removed.");
      } else {
        setPosts((prev) =>
          prev.map((p) => (p.id === post.id ? res.post : p)),
        );
        toast(
          "success",
          action === "approve" ? "Post approved." : "Post regenerated.",
        );
      }
      // Approving / rejecting the last pending draft flips the
      // campaign to ready — refresh the header to show it.
      await load();
    } catch (err) {
      toast(
        "error",
        apiErrorMessage(err, `Could not ${action} the post.`),
      );
    } finally {
      setBusyPostId(null);
    }
  }

  async function publishNow(post: Post) {
    if (!selectedId) return;
    setBusyPostId(post.id);
    try {
      await apiPost(
        `/workspaces/${selectedId}/content/posts/${post.id}/publish-now`,
        {},
      );
      toast("success", "Publishing started.");
      await load();
    } catch (err) {
      toast("error", apiErrorMessage(err, "Could not publish the post."));
    } finally {
      setBusyPostId(null);
    }
  }

  if (loading || wsLoading) {
    return (
      <div className="space-y-6">
        <p className="text-sm font-bold text-plum-mid">Loading campaign…</p>
      </div>
    );
  }

  if (error || !campaign) {
    return (
      <div className="space-y-6">
        <p role="alert" className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
          {error ?? "Campaign not found."}
        </p>
        <Link href="/app/campaigns" className="text-sm font-bold text-plum-dark underline">
          Back to campaigns
        </Link>
      </div>
    );
  }

  const approved = posts.filter((p) => p.approved_at !== null).length;

  return (
    <div className="space-y-6">
      <header>
        <Link
          href="/app/campaigns"
          className="text-sm font-bold text-plum-mid underline"
        >
          ← Back to campaigns
        </Link>
        <h1 className="mt-2 text-4xl font-extrabold tracking-tight text-plum-dark">
          {campaign.subject}
        </h1>
        <div className="mt-3 flex flex-wrap items-center gap-3">
          <span
            className={`rounded-full px-3 py-1 text-xs font-bold ${campaignStatusPillClass(campaign.status)}`}
          >
            {statusLabel(campaign.status)}
          </span>
          <span className="text-sm font-bold text-plum-mid">
            {campaign.generated_count} of{" "}
            {campaign.total_posts === null
              ? "unlimited"
              : campaign.total_posts}{" "}
            posts generated · {approved} approved
          </span>
          <span className="text-sm font-bold text-plum-mid">
            Created {formatDate(campaign.created_at)}
          </span>
        </div>
        <p className="mt-1 text-sm font-bold text-plum-mid">
          {campaign.total_posts === null
            ? `Post ${campaign.published_count} · unlimited`
            : `Post ${campaign.published_count} of ${campaign.total_posts}`}{" "}
          · Every {campaign.interval_hours}h
          {campaign.next_run_at &&
            ` · next post in ${formatNextRunGap(campaign.next_run_at) ?? "—"}`}
        </p>
        {campaign.last_error && (
          <p role="alert" className="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
            {campaign.last_error}
          </p>
        )}
        <div className="mt-4 flex flex-wrap gap-2">
          {campaign.status === "draft" && (
            <button
              type="button"
              onClick={() => void generate()}
              disabled={generateBusy}
              className={btnDark}
            >
              {generateBusy ? "Starting…" : "Generate posts"}
            </button>
          )}
          {(campaign.status === "draft" || campaign.status === "stopped") && (
            <button
              type="button"
              onClick={() => void startAuto()}
              disabled={autoBusy}
              className={btnDark}
            >
              {autoBusy ? "Starting…" : "Start auto"}
            </button>
          )}
          {campaign.status === "active" && (
            <button
              type="button"
              onClick={() => void stopAuto()}
              disabled={autoBusy}
              className={btnDark}
            >
              {autoBusy ? "Stopping…" : "Stop"}
            </button>
          )}
          {armedDelete ? (
            <>
              <button
                type="button"
                onClick={() => void deleteCampaign()}
                disabled={deleteBusy}
                className="inline-flex min-h-11 items-center justify-center rounded-full bg-red-50 px-5 py-2.5 text-sm font-bold text-red-700 transition hover:bg-red-100 disabled:opacity-50"
              >
                {deleteBusy ? "Deleting…" : "Confirm delete"}
              </button>
              <button
                type="button"
                onClick={() => setArmedDelete(false)}
                className={btnLight}
              >
                Keep campaign
              </button>
            </>
          ) : (
            <button
              type="button"
              onClick={() => setArmedDelete(true)}
              className={btnLight}
            >
              Delete
            </button>
          )}
        </div>
      </header>

      <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
        <h2 className="text-lg font-extrabold text-plum-dark">
          Generated posts
        </h2>
        {campaign.status === "generating" && posts.length === 0 && (
          <p className="mt-4 text-sm font-bold text-plum-mid">
            Generating your posts… they will appear here as they are ready.
          </p>
        )}
        {campaign.status === "draft" && posts.length === 0 && (
          <p className="mt-4 text-sm font-bold text-plum-mid">
            No posts yet — press “Generate posts” to write{" "}
            {campaign.total_posts === null
              ? "drafts"
              : `${campaign.total_posts} draft${campaign.total_posts === 1 ? "" : "s"}`}{" "}
            with AI, or press “Start auto” to publish one fresh post every{" "}
            {campaign.interval_hours}h.
          </p>
        )}
        {posts.length > 0 && (
          <ul className="mt-4 space-y-4">
            {posts.map((post) => {
              const isApproved = post.approved_at !== null;
              const busy = busyPostId === post.id;
              return (
                <li
                  key={post.id}
                  className="rounded-2xl border border-purple/20 px-4 py-4"
                >
                  <div className="flex flex-wrap items-center gap-2">
                    <span
                      className={`rounded-full px-3 py-1 text-xs font-bold ${postStatusPillClass(post.status)}`}
                    >
                      {post.status}
                    </span>
                    <span className="rounded-full bg-mist px-3 py-1 text-xs font-bold text-plum-mid">
                      {isApproved ? "Approved" : "Pending"}
                    </span>
                  </div>
                  <p className="mt-3 whitespace-pre-wrap text-sm font-medium text-plum">
                    {post.text ?? "—"}
                  </p>
                  <div className="mt-3 flex flex-wrap gap-2">
                    {!isApproved && post.status === "draft" && (
                      <>
                        <button
                          type="button"
                          onClick={() => void postAction(post, "approve")}
                          disabled={busy}
                          className={btnDark}
                        >
                          Approve
                        </button>
                        <button
                          type="button"
                          onClick={() => void postAction(post, "reject")}
                          disabled={busy}
                          className={btnLight}
                        >
                          Reject
                        </button>
                        <button
                          type="button"
                          onClick={() => void postAction(post, "regenerate")}
                          disabled={busy}
                          className={btnLight}
                        >
                          Regenerate
                        </button>
                      </>
                    )}
                    {isApproved && (
                      <button
                        type="button"
                        onClick={() => void publishNow(post)}
                        disabled={busy || post.status !== "draft"}
                        className={btnDark}
                      >
                        {post.status === "draft" ? "Publish now" : "Publishing…"}
                      </button>
                    )}
                  </div>
                </li>
              );
            })}
          </ul>
        )}
      </section>
    </div>
  );
}
