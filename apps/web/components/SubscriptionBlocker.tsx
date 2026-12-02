"use client";

import Link from "next/link";

/**
 * Subscription gate (Module 11 Phase 1): shown INSTEAD of a creation
 * form — the campaign form on /app/campaigns, the composer on
 * /app/content — when the selected workspace has no active subscription
 * or trial. The API would answer 422 after the user typed everything,
 * so the card stops them before that: it names the workspace (the
 * picker defaults to the newest workspace and can silently land on an
 * unsubscribed one) and offers the trial + plans. Read-only lists
 * stay visible behind it — only the action is gated.
 */
export default function SubscriptionBlocker({
  workspaceName,
  contextLabel,
  trialAvailable,
  trialBusy,
  onStartTrial,
}: {
  workspaceName: string;
  /** What the gated action is, e.g. "create campaigns" / "write posts". */
  contextLabel: string;
  trialAvailable: boolean;
  trialBusy: boolean;
  onStartTrial: () => void;
}) {
  return (
    <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
      <h2 className="text-xl font-extrabold text-plum-dark">
        Subscription needed
      </h2>
      <p className="mt-2 max-w-2xl text-sm font-bold text-plum-mid">
        This workspace ({workspaceName}) has no active subscription or
        trial. Start a free trial to {contextLabel}, or pick a plan.
      </p>
      <div className="mt-4 flex flex-wrap gap-3">
        {trialAvailable && (
          <button
            type="button"
            onClick={onStartTrial}
            disabled={trialBusy}
            className="inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50"
          >
            {trialBusy ? "Starting trial…" : "Start a free trial"}
          </button>
        )}
        <Link
          href="/app/billing/plans"
          className="inline-flex min-h-11 items-center justify-center rounded-full bg-white px-5 py-2.5 text-sm font-bold text-plum-dark shadow-sm transition hover:bg-lilac-deep"
        >
          View plans
        </Link>
      </div>
    </section>
  );
}
