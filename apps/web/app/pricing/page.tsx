import type { Metadata } from "next";
import Link from "next/link";
import { API_BASE_URL } from "@/lib/api-server";

export const dynamic = "force-dynamic";

export const metadata: Metadata = {
  title: "Plans and Pricing | Socirova",
  description: "Compare Socirova's published subscription plans, AI credits, social accounts and billing options.",
};

type Price = {
  id: number;
  currency: string;
  billing_interval: "monthly" | "yearly";
  amount_minor: number;
  gateway_eligible: boolean;
};
type Entitlement = { enabled: boolean; limit: number | null };
type Plan = {
  id: string;
  name: string;
  description: string | null;
  trial_days: number;
  prices: Price[];
  entitlements: Record<string, Entitlement>;
};

async function plans(): Promise<Plan[] | null> {
  try {
    const response = await fetch(`${API_BASE_URL}/public/plans`, {
      cache: "no-store",
      signal: AbortSignal.timeout(10000),
    });
    if (!response.ok) return null;
    const body = (await response.json()) as { data?: { plans?: Plan[] } };
    return body.data?.plans ?? [];
  } catch {
    return null;
  }
}

function allowance(plan: Plan, key: string): string {
  const feature = plan.entitlements[key];
  if (!feature?.enabled) return "Not included";
  if (key.endsWith(".enabled")) return "Included";
  return feature.limit === null ? "Unlimited" : feature.limit.toLocaleString();
}

const featureLabels: Array<[string, string]> = [
  ["social_accounts.max", "Connected social accounts"],
  ["brands.max", "Brands"],
  ["team_members.max", "Team seats"],
  ["scheduled_posts.monthly", "Scheduled posts / month"],
  ["ai_text_credits.monthly", "AI text credits / month"],
  ["ai_image_credits.monthly", "AI image credits / month"],
  ["storage_bytes.max", "Storage (bytes)"],
  ["approval_workflow.enabled", "Approval workflow"],
];

export default async function PricingPage() {
  const catalog = await plans();

  return (
    <main className="min-h-screen bg-paper py-14">
      <div className="mx-auto max-w-6xl px-4 sm:px-6">
        <header className="mb-10 max-w-3xl">
          <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">Socirova pricing</h1>
          <p className="mt-3 text-base text-plum-mid">
            Live published plans and feature allowances from the Socirova platform.
          </p>
        </header>

        {catalog === null ? (
          <section role="alert" className="rounded-3xl bg-white p-8 text-plum-mid">
            Pricing is temporarily unavailable. Please try again shortly.
          </section>
        ) : catalog.length === 0 ? (
          <section className="rounded-3xl bg-white p-8 text-plum-mid">
            No subscription plans are published yet. Contact our team for launch updates.
          </section>
        ) : (
          <section className="grid gap-5 md:grid-cols-2 lg:grid-cols-3" aria-label="Subscription plans">
            {catalog.map((plan) => {
              const bdt = plan.prices.filter((price) => price.currency === "BDT");
              const other = plan.prices.filter((price) => price.currency !== "BDT");
              return (
                <article key={plan.id} className="rounded-[28px] bg-white p-6 shadow-sm">
                  <h2 className="text-2xl font-extrabold text-plum-dark">{plan.name}</h2>
                  <p className="mt-2 text-sm text-plum-mid">{plan.description ?? "Subscription plan"}</p>
                  <p className="mt-2 text-xs font-bold text-plum-mid">
                    {plan.trial_days > 0 ? `${plan.trial_days}-day trial available for eligible workspaces` : "No free trial"}
                  </p>
                  <div className="mt-5 space-y-2">
                    {bdt.map((price) => (
                      <div key={price.id} className="rounded-xl bg-lilac p-3 text-plum-dark">
                        <strong>BDT {(price.amount_minor / 100).toFixed(2)}</strong>
                        <span className="ml-2 text-xs">/ {price.billing_interval}</span>
                        {!price.gateway_eligible && (
                          <div className="text-xs">Not currently eligible for SSLCOMMERZ checkout</div>
                        )}
                      </div>
                    ))}
                    {other.map((price) => (
                      <p key={price.id} className="text-xs text-plum-mid">
                        {price.currency} {(price.amount_minor / 100).toFixed(2)} / {price.billing_interval}
                        {" "}· Checkout availability varies
                      </p>
                    ))}
                  </div>
                  <ul className="mt-6 space-y-2 text-sm text-plum-mid">
                    {featureLabels.map(([key, label]) => (
                      <li key={key} className="flex justify-between gap-3 border-b border-purple/10 pb-2">
                        <span>{label}</span>
                        <strong className="text-right text-plum-dark">{allowance(plan, key)}</strong>
                      </li>
                    ))}
                  </ul>
                  <Link href="/register" className="mt-6 block rounded-full bg-plum-dark px-5 py-3 text-center text-sm font-bold text-white">
                    Get started
                  </Link>
                </article>
              );
            })}
          </section>
        )}
      </div>
    </main>
  );
}
