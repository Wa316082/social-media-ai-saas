import type { Entitlement, Subscription } from "./api";

/**
 * Human-readable labels for entitlement feature keys (PlanFeature in the
 * API: apps/api/app/Enums/PlanFeature.php). The billing pages must never
 * show a raw `feature_key` — this map is the single place that turns a
 * key into plain language.
 */
export const FEATURE_LABELS: Record<string, string> = {
  "social_accounts.max": "Connected accounts",
  "brands.max": "Brands",
  "team_members.max": "Team members",
  "scheduled_posts.monthly": "Scheduled posts",
  "ai_text_credits.monthly": "AI text credits",
  "ai_image_credits.monthly": "AI image credits",
  "storage_bytes.max": "Storage",
  "approval_workflow.enabled": "Approval workflow",
};

export function featureLabel(featureKey: string): string {
  return FEATURE_LABELS[featureKey] ?? featureKey;
}

export function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  const units = ["KB", "MB", "GB", "TB"];
  let value = bytes / 1024;
  let unit = 0;
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit += 1;
  }
  const rounded = value >= 100 ? Math.round(value) : Math.round(value * 10) / 10;
  return `${rounded} ${units[unit]}`;
}

/**
 * What an entitlement means to a customer: "up to 5", "500 / month",
 * "Enabled", or null when the feature is disabled on this plan
 * (callers render those struck-through or omit them).
 */
export function formatEntitlementValue(e: Entitlement): string | null {
  if (!e.is_enabled) return null;
  if (e.feature_key === "storage_bytes.max" && e.limit_value !== null) {
    return `up to ${formatBytes(e.limit_value)}`;
  }
  if (e.limit_value === null) return "Enabled";
  if (e.feature_key.endsWith(".monthly")) {
    return `${e.limit_value.toLocaleString()} / month`;
  }
  return `up to ${e.limit_value.toLocaleString()}`;
}

/** The connected-accounts limit from a subscription's entitlements, if any. */
export function connectedAccountsLimit(
  entitlements: Entitlement[] | undefined | null,
): number | null {
  const found = (entitlements ?? []).find(
    (e) => e.feature_key === "social_accounts.max" && e.is_enabled,
  );
  return found?.limit_value ?? null;
}

/**
 * Whether a workspace currently has access — mirrors the API's
 * WorkspaceEntitlementService::hasCurrentAccess (Module 11 Phase 1):
 * a subscription in trialing/active whose current period has not
 * ended (and, while trialing, whose trial has not ended). A null
 * subscription, a past period, or an expired trial all mean "no
 * access" — the pages show the subscription blocker instead of
 * offering an action the API would reject with 422.
 */
export function hasActiveSubscription(
  sub: Subscription | null | undefined,
): boolean {
  if (!sub) return false;
  if (sub.status !== "trialing" && sub.status !== "active") return false;
  if (!sub.current_period_ends_at) return false;
  if (new Date(sub.current_period_ends_at).getTime() <= Date.now()) {
    return false;
  }
  if (sub.status === "trialing") {
    if (!sub.trial_ends_at) return false;
    if (new Date(sub.trial_ends_at).getTime() <= Date.now()) return false;
  }
  return true;
}

export function formatDate(iso: string | null | undefined): string {
  if (!iso) return "—";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleDateString("en-GB", {
    day: "numeric",
    month: "short",
    year: "numeric",
  });
}

export function formatDateTime(iso: string | null | undefined): string {
  if (!iso) return "—";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleDateString("en-GB", {
    day: "numeric",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

/** Whole days left until an ISO date, or null when there is no date. */
export function daysUntil(iso: string | null | undefined): number | null {
  if (!iso) return null;
  const ms = new Date(iso).getTime() - Date.now();
  if (Number.isNaN(ms)) return null;
  return Math.max(0, Math.ceil(ms / 86_400_000));
}

/**
 * Pill colours for subscription / payment / fulfilment statuses.
 * Active things read mint; problems read muted terracotta/red; everything
 * else reads lilac/mist. No invented status is ever shown — only values
 * the API actually returned.
 */
export function statusPillClass(status: string): string {
  const s = status.toLowerCase();
  if (s === "active" || s === "trialing" || s === "applied" || s === "verified" || s === "success" || s === "successful") {
    return "bg-mint text-plum-dark";
  }
  if (s === "past_due" || s === "held" || s === "pending" || s === "processing") {
    return "bg-lilac-deep text-plum-dark";
  }
  if (s === "cancelled" || s === "canceled" || s === "failed" || s === "fail" || s === "ended") {
    return "bg-red-50 text-red-700";
  }
  return "bg-mist text-plum-mid";
}

/**
 * Pill colours for content post statuses (Module 10). Published reads
 * mint, failed reads muted terracotta/red, partial reads amber, the
 * in-flight states read lilac, and drafts read mist.
 */
export function postStatusPillClass(status: string): string {
  const s = status.toLowerCase();
  if (s === "published") return "bg-mint text-plum-dark";
  if (s === "failed") return "bg-red-50 text-red-700";
  if (s === "partial") return "bg-amber-400 text-plum-dark";
  if (s === "scheduled" || s === "queued" || s === "publishing") {
    return "bg-lilac-deep text-plum-dark";
  }
  return "bg-mist text-plum-mid";
}

/**
 * Pill colours for campaign statuses (Module 11 Phase 1 + Phase 2).
 * Ready / active / completed read mint, awaiting approval reads amber,
 * generating reads lilac, and drafts / stopped read mist.
 */
export function campaignStatusPillClass(status: string): string {
  const s = status.toLowerCase();
  if (s === "ready" || s === "active" || s === "completed") {
    return "bg-mint text-plum-dark";
  }
  if (s === "awaiting_approval") return "bg-amber-400 text-plum-dark";
  if (s === "generating") return "bg-lilac-deep text-plum-dark";
  return "bg-mist text-plum-mid";
}
