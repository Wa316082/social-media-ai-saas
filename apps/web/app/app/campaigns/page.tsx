"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import {
  ApiError,
  apiDelete,
  apiGet,
  apiPost,
  type Campaign,
  type CampaignsResponse,
  type SocialAccount,
  type SocialAccountsResponse,
  type Subscription,
  type SubscriptionResponse,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import {
  campaignStatusPillClass,
  formatDate,
  hasActiveSubscription,
} from "@/lib/entitlements";
import { useToast } from "@/lib/toast";
import { startTrialForWorkspace } from "@/lib/trial";
import { useWorkspaces } from "@/lib/useWorkspaces";
import CreateWorkspaceForm from "@/components/CreateWorkspaceForm";
import SubscriptionBlocker from "@/components/SubscriptionBlocker";

/**
 * Campaigns (Module 11 Phase 1 + Phase 2 auto-scheduling, docs §19):
 * a subject + an optional number of posts (blank = unlimited until
 * stopped) + an interval in hours, approved by hand or published
 * automatically once started. The list shows each campaign's status,
 * progress ("Post X of Y" / "Post X · unlimited") and, while active,
 * when the next post is due; the form creates one in the order
 * subject → how many posts → hours interval → social accounts.
 *
 * Everything comes from the API: the campaign list, the connected
 * accounts (same source as the composer). Nothing is invented — an
 * empty list renders as an honest empty state.
 */

/**
 * Human message for an API failure. Laravel validation 422s carry the
 * real message inside `errors`, while top-level `message` is just
 * "The given data was invalid." — so prefer the first field error,
 * without its field prefix. (Same helper as the content page.)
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
const inputClass =
  "mt-1.5 w-full rounded-2xl border border-purple/30 bg-white px-4 py-3 text-sm font-medium text-plum outline-none focus:border-purple focus:ring-2 focus:ring-lavender";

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

/** Quick-pick intervals for the create form (hours between posts). */
const INTERVAL_OPTIONS = [1, 2, 4, 6, 12];

/**
 * Rough posts per day for an interval, for the free-tier estimate:
 * every 1h ≈ 24/day, every 2h ≈ 12/day, every 4h ≈ 6/day, and so on.
 */
function postsPerDay(intervalHours: number): number {
  return Math.round(24 / intervalHours);
}

export default function CampaignsPage() {
  const user = useRequireLogin();
  const { toast } = useToast();
  const { workspaces, selectedId, selected, loading: wsLoading } =
    useWorkspaces();

  const [campaigns, setCampaigns] = useState<Campaign[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const [accounts, setAccounts] = useState<SocialAccount[]>([]);
  const [accountsLoading, setAccountsLoading] = useState(true);

  // Subscription gate (Module 11 Phase 1): the form is offered only
  // when the selected workspace has an active subscription or trial —
  // the API would answer 422 after the user typed everything, so the
  // blocker card replaces the form instead. The list below stays
  // visible either way: it is read-only history.
  const [subscription, setSubscription] = useState<Subscription | null>(
    null,
  );
  const [trialAvailable, setTrialAvailable] = useState(false);
  const [trialBusy, setTrialBusy] = useState(false);
  const [subLoaded, setSubLoaded] = useState(false);

  // Create form state — in the exact order shown: subject, how many
  // posts, hours interval, social accounts. totalPosts stays a string
  // so a blank field means unlimited, and intervalHours stays a
  // string so a custom value can be typed (both default: 10, 2h).
  const [subject, setSubject] = useState("");
  const [totalPosts, setTotalPosts] = useState("10");
  const [totalPostsError, setTotalPostsError] = useState<string | null>(null);
  const [intervalHours, setIntervalHours] = useState("2");
  const [intervalError, setIntervalError] = useState<string | null>(null);
  const [selectedAccountIds, setSelectedAccountIds] = useState<number[]>([]);
  const [creating, setCreating] = useState(false);
  const [armedDeleteId, setArmedDeleteId] = useState<number | null>(null);
  const [deleteBusy, setDeleteBusy] = useState(false);

  const loadCampaigns = useCallback(async () => {
    if (!user || !selectedId) {
      setLoading(false);
      return;
    }
    setLoading(true);
    setError(null);
    try {
      const res = await apiGet<CampaignsResponse>(
        `/workspaces/${selectedId}/campaigns`,
      );
      setCampaigns(res.campaigns.data);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      setError(apiErrorMessage(err, "Could not load campaigns."));
    } finally {
      setLoading(false);
    }
  }, [user, selectedId]);

  const loadAccounts = useCallback(async () => {
    if (!user || !selectedId) {
      setAccountsLoading(false);
      return;
    }
    setAccountsLoading(true);
    try {
      const res = await apiGet<SocialAccountsResponse>(
        `/workspaces/${selectedId}/social-accounts`,
      );
      // Same source as the composer: connected accounts only.
      setAccounts(
        res.providers.flatMap((p) =>
          p.accounts.filter((a) => a.status === "connected"),
        ),
      );
    } catch {
      setAccounts([]);
    } finally {
      setAccountsLoading(false);
    }
  }, [user, selectedId]);

  useEffect(() => {
    void loadCampaigns();
  }, [loadCampaigns]);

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

  useEffect(() => {
    void loadAccounts();
  }, [loadAccounts]);

  function toggleAccount(id: number) {
    setSelectedAccountIds((prev) =>
      prev.includes(id) ? prev.filter((a) => a !== id) : [...prev, id],
    );
  }

  async function createCampaign() {
    if (!selectedId) return;
    // Blank = unlimited: the campaign runs until Stop is pressed.
    let count: number | null = null;
    if (totalPosts.trim() !== "") {
      count = Number(totalPosts);
      if (!Number.isInteger(count) || count < 1 || count > 50) {
        setTotalPostsError(
          "How many posts must be a whole number from 1 to 50 — or leave it blank to run until you press Stop.",
        );
        return;
      }
    }
    setTotalPostsError(null);
    const interval = Number(intervalHours);
    if (!Number.isInteger(interval) || interval < 1 || interval > 24) {
      setIntervalError("Hours between posts must be a whole number from 1 to 24.");
      return;
    }
    setIntervalError(null);
    if (selectedAccountIds.length === 0) {
      toast("error", "Pick at least one social account.");
      return;
    }
    setCreating(true);
    try {
      const res = await apiPost<{ campaign: Campaign }>(
        `/workspaces/${selectedId}/campaigns`,
        {
          subject: subject.trim(),
          total_posts: count,
          interval_hours: interval,
          social_account_ids: selectedAccountIds,
        },
      );
      toast("success", "Campaign created.");
      setSubject("");
      setTotalPosts("10");
      setIntervalHours("2");
      setSelectedAccountIds([]);
      setCampaigns((prev) => [res.campaign, ...prev]);
    } catch (err) {
      toast("error", apiErrorMessage(err, "Could not create the campaign."));
    } finally {
      setCreating(false);
    }
  }

  async function deleteCampaign(id: number) {
    if (!selectedId) return;
    setDeleteBusy(true);
    try {
      await apiDelete(`/workspaces/${selectedId}/campaigns/${id}`);
      toast("success", "Campaign deleted.");
      setCampaigns((prev) => prev.filter((c) => c.id !== id));
      setArmedDeleteId(null);
    } catch (err) {
      toast("error", apiErrorMessage(err, "Could not delete the campaign."));
    } finally {
      setDeleteBusy(false);
    }
  }

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          Campaigns
        </h1>
        <p className="mt-2 max-w-2xl text-sm font-bold text-plum-mid">
          Give a subject, say how many posts to write (or leave it blank
          to run until you press Stop), pick how often to post and your
          accounts — then start auto-publishing, or approve each draft
          by hand{selected ? ` for ${selected.name}` : ""}.
        </p>
      </header>

      {!wsLoading && workspaces.length === 0 && <CreateWorkspaceForm />}

      {/* Create form — gated on an active subscription/trial (Module 11
          Phase 1): without one the blocker card names the workspace
          instead of letting the user fill the form and fail after. */}
      {selectedId &&
        (subLoaded ? (
          hasActiveSubscription(subscription) ? (
            <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
              <h2 className="text-lg font-extrabold text-plum-dark">
                New campaign
              </h2>
          <div className="mt-4 space-y-4">
            <div>
              <label
                htmlFor="campaign-subject"
                className="text-sm font-bold text-plum-dark"
              >
                Subject
              </label>
              <textarea
                id="campaign-subject"
                value={subject}
                onChange={(e) => setSubject(e.target.value)}
                rows={3}
                maxLength={2000}
                placeholder="e.g. Summer sale for our bakery — fresh pastries, 20% off this weekend"
                className={inputClass}
              />
            </div>
            <div>
              <label
                htmlFor="campaign-total-posts"
                className="text-sm font-bold text-plum-dark"
              >
                How many posts
              </label>
              <input
                id="campaign-total-posts"
                type="number"
                inputMode="numeric"
                min={1}
                max={50}
                value={totalPosts}
                onChange={(e) => {
                  setTotalPosts(e.target.value);
                  setTotalPostsError(null);
                }}
                className={inputClass}
              />
              <p className="mt-1.5 text-sm font-bold text-plum-mid">
                Leave blank to run until you press Stop.
              </p>
              {totalPostsError && (
                <p role="alert" className="mt-1.5 text-sm font-bold text-red-700">
                  {totalPostsError}
                </p>
              )}
            </div>
            <div>
              <label
                htmlFor="campaign-interval-hours"
                className="text-sm font-bold text-plum-dark"
              >
                Hours between posts
              </label>
              <div
                className="mt-2 flex flex-wrap gap-2"
                role="group"
                aria-label="Hours between posts"
              >
                {INTERVAL_OPTIONS.map((hours) => {
                  const active = intervalHours === String(hours);
                  return (
                    <button
                      key={hours}
                      type="button"
                      aria-pressed={active}
                      onClick={() => {
                        setIntervalHours(String(hours));
                        setIntervalError(null);
                      }}
                      className={`rounded-full px-4 py-2 text-sm font-bold transition ${
                        active
                          ? "bg-plum-dark text-white shadow-sm"
                          : "bg-mist text-plum-dark hover:bg-lilac"
                      }`}
                    >
                      {hours}h
                    </button>
                  );
                })}
              </div>
              <div className="mt-2 flex items-center gap-2">
                <label
                  htmlFor="campaign-interval-hours"
                  className="shrink-0 text-sm font-bold text-plum-mid"
                >
                  Custom
                </label>
                <input
                  id="campaign-interval-hours"
                  type="number"
                  inputMode="numeric"
                  min={1}
                  max={24}
                  value={intervalHours}
                  onChange={(e) => {
                    setIntervalHours(e.target.value);
                    setIntervalError(null);
                  }}
                  className={`${inputClass} max-w-32`}
                />
                <span className="text-sm font-bold text-plum-mid">hours</span>
              </div>
              {(() => {
                const interval = Number(intervalHours);
                if (!Number.isInteger(interval) || interval < 1 || interval > 24) {
                  return null;
                }
                const perDay = postsPerDay(interval);
                return (
                  <>
                    <p className="mt-1.5 text-sm font-bold text-plum-mid">
                      Every {interval}h ≈ {perDay} post{perDay === 1 ? "" : "s"}
                      /day.
                    </p>
                    {interval === 1 && (
                      <p
                        role="alert"
                        className="mt-1.5 rounded-2xl bg-amber-50 px-4 py-3 text-sm font-bold text-amber-800"
                      >
                        Every hour is about 24 posts a day — more than the
                        ~20/day Gemini free tier, so posts may fail once the
                        daily limit is reached. Pick 2h or more to stay
                        inside it.
                      </p>
                    )}
                  </>
                );
              })()}
              {intervalError && (
                <p role="alert" className="mt-1.5 text-sm font-bold text-red-700">
                  {intervalError}
                </p>
              )}
            </div>
            <fieldset>
              <legend className="text-sm font-bold text-plum-dark">
                Social accounts
              </legend>
              {accountsLoading ? (
                <p className="mt-1.5 text-sm font-bold text-plum-mid">
                  Loading accounts…
                </p>
              ) : accounts.length === 0 ? (
                <p className="mt-1.5 text-sm font-bold text-plum-mid">
                  No connected accounts yet — connect one on the{" "}
                  <Link href="/app/accounts" className="underline">
                    Social Accounts
                  </Link>{" "}
                  page first.
                </p>
              ) : (
                <div className="mt-2 flex flex-wrap gap-2">
                  {accounts.map((account) => {
                    const active = selectedAccountIds.includes(account.id);
                    return (
                      <button
                        key={account.id}
                        type="button"
                        aria-pressed={active}
                        onClick={() => toggleAccount(account.id)}
                        className={`rounded-full px-4 py-2 text-sm font-bold transition ${
                          active
                            ? "bg-plum-dark text-white shadow-sm"
                            : "bg-mist text-plum-dark hover:bg-lilac"
                        }`}
                      >
                        {account.name} ({account.provider})
                      </button>
                    );
                  })}
                </div>
              )}
            </fieldset>
            <p className="text-sm font-bold text-plum-mid">
              After creating, open the campaign and press “Start auto” to
              publish one fresh post every interval — or press “Generate
              posts” and approve each draft by hand instead.
            </p>
            <button
              type="button"
              onClick={() => void createCampaign()}
              disabled={creating || subject.trim() === ""}
              className={btnDark}
            >
              {creating ? "Creating…" : "Create campaign"}
            </button>
          </div>
            </section>
          ) : (
            <SubscriptionBlocker
              workspaceName={selected?.name ?? "This workspace"}
              contextLabel="create campaigns"
              trialAvailable={trialAvailable}
              trialBusy={trialBusy}
              onStartTrial={() => void startTrial()}
            />
          )
        ) : (
          <p className="text-sm font-bold text-plum-mid">
            Checking your subscription…
          </p>
        ))}

      {/* List */}
      <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
        <h2 className="text-lg font-extrabold text-plum-dark">
          Your campaigns
        </h2>
        {loading ? (
          <p className="mt-4 text-sm font-bold text-plum-mid">
            Loading campaigns…
          </p>
        ) : error ? (
          <p role="alert" className="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
            {error}
          </p>
        ) : campaigns.length === 0 ? (
          <p className="mt-4 text-sm font-bold text-plum-mid">
            No campaigns yet — create your first one above.
          </p>
        ) : (
          <ul className="mt-4 space-y-3">
            {campaigns.map((campaign) => (
              <li
                key={campaign.id}
                className="flex flex-wrap items-center gap-3 rounded-2xl border border-purple/20 px-4 py-3"
              >
                <span
                  className={`rounded-full px-3 py-1 text-xs font-bold ${campaignStatusPillClass(campaign.status)}`}
                >
                  {statusLabel(campaign.status)}
                </span>
                <Link
                  href={`/app/campaigns/${campaign.id}`}
                  className="min-w-0 flex-1 truncate text-sm font-bold text-plum-dark underline-offset-2 hover:underline"
                >
                  {campaign.subject}
                </Link>
                <span className="text-sm font-bold text-plum-mid">
                  {campaign.total_posts === null
                    ? `Post ${campaign.published_count} · unlimited`
                    : `Post ${campaign.published_count} of ${campaign.total_posts}`}
                </span>
                {campaign.next_run_at && (
                  <span className="text-sm font-bold text-plum-mid">
                    next post in {formatNextRunGap(campaign.next_run_at) ?? "—"}
                  </span>
                )}
                <span className="text-sm font-bold text-plum-mid">
                  {formatDate(campaign.created_at)}
                </span>
                {armedDeleteId === campaign.id ? (
                  <span className="flex gap-2">
                    <button
                      type="button"
                      onClick={() => void deleteCampaign(campaign.id)}
                      disabled={deleteBusy}
                      className="rounded-full bg-red-50 px-4 py-2 text-sm font-bold text-red-700 transition hover:bg-red-100 disabled:opacity-50"
                    >
                      {deleteBusy ? "Deleting…" : "Confirm delete"}
                    </button>
                    <button
                      type="button"
                      onClick={() => setArmedDeleteId(null)}
                      className={btnLight}
                    >
                      Keep
                    </button>
                  </span>
                ) : (
                  <button
                    type="button"
                    onClick={() => setArmedDeleteId(campaign.id)}
                    className={btnLight}
                  >
                    Delete
                  </button>
                )}
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
