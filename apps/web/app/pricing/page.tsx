import type { Metadata } from "next";
import SectionHeading from "@/components/SectionHeading";
import CtaButton from "@/components/CtaButton";
import PricingCard from "@/components/PricingCard";
import FaqAccordion from "@/components/FaqAccordion";
import { PRICING_TIERS, TRIAL_NOTE } from "@/lib/pricing";
import { SITE_URL } from "@/lib/site";

export const metadata: Metadata = {
  title: "Pricing",
  description:
    "Socirova pricing: Starter, Growth, and Agency plans with a free trial (one per workspace). Compare social accounts, brands, team members, scheduled posts, AI credits, storage, and approvals.",
  alternates: { canonical: `${SITE_URL}/pricing` },
  openGraph: {
    title: "Pricing | Socirova",
    description:
      "Starter, Growth, and Agency plans with a free trial (one per workspace). Compare plans and pick the one that fits.",
    type: "website",
    siteName: "Socirova",
    url: `${SITE_URL}/pricing`,
  },
  twitter: {
    card: "summary",
    title: "Pricing | Socirova",
    description:
      "Starter, Growth, and Agency plans with a free trial (one per workspace).",
  },
  robots: { index: true, follow: true },
};

const COMPARISON_ROWS: Array<{
  label: string;
  values: [string, string, string];
}> = [
  { label: "Connected social accounts", values: ["3", "10", "30"] },
  { label: "Brands / workspaces", values: ["1", "3", "10"] },
  { label: "Team members", values: ["1", "5", "15"] },
  { label: "Scheduled posts per month", values: ["50", "200", "1,000"] },
  {
    label: "AI text and image credits per month",
    values: ["20", "100", "500"],
  },
  { label: "Storage", values: ["1 GB", "10 GB", "50 GB"] },
  {
    label: "Approval workflow",
    values: ["—", "Included", "Included"],
  },
];

export default function PricingPage() {
  return (
    <>
      <section style={{ paddingTop: "3rem" }}>
        <h1>Pricing</h1>
        <p className="hero-sub">
          Three plans, one free trial per workspace. Pick the plan that fits
          the number of accounts, brands, and teammates you manage.
        </p>
        <p className="warning">
          Prices shown on this page are placeholders — to be confirmed before
          launch. The live plan catalog and prices in the billing portal
          always come from the API, and only BDT prices in the SSLCOMMERZ
          range can be purchased there.
        </p>
      </section>

      <section aria-label="Plan comparison">
        <div className="plan-grid">
          {PRICING_TIERS.map((tier) => (
            <PricingCard key={tier.name} tier={tier} />
          ))}
        </div>
      </section>

      <section>
        <SectionHeading
          eyebrow="Compare"
          title="Compare plans side by side"
        />
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th scope="col">Feature</th>
                <th scope="col">Starter</th>
                <th scope="col">Growth</th>
                <th scope="col">Agency</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <th scope="row">Monthly price (placeholder)</th>
                <td>$19</td>
                <td>$49</td>
                <td>$99</td>
              </tr>
              {COMPARISON_ROWS.map((row) => (
                <tr key={row.label}>
                  <th scope="row">{row.label}</th>
                  {row.values.map((value, i) => (
                    <td key={i}>{value}</td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <p className="muted">
          Feature limits follow the plan entitlements in the product
          documentation. The numbers above are illustrative placeholders;
          the entitlements attached to a live plan in the billing portal are
          what a subscription actually grants.
        </p>
      </section>

      <section className="bleed bleed-tint">
        <div className="bleed-inner">
          <SectionHeading
            eyebrow="Trial"
            title="Start with a free trial"
          />
          <p>{TRIAL_NOTE}</p>
          <p>
            Subscriptions are one-off paid periods — there is no automatic
            recurring charge. When a period ends, you choose whether to buy
            a new one. Payments are made through SSLCOMMERZ and verified
            server-side before access is granted.
          </p>
          <div className="cta-row">
            <CtaButton href="/register">Create an account</CtaButton>
            <CtaButton href="/app/billing/plans" variant="secondary">
              View the live plan catalog
            </CtaButton>
          </div>
        </div>
      </section>

      <section style={{ paddingTop: "3rem" }}>
        <SectionHeading eyebrow="FAQ" title="Pricing questions" />
        <FaqAccordion
          items={[
            {
              question: "How does the free trial work?",
              answer:
                "Every workspace gets one free trial. After the trial ends, pick a plan to keep posting — a workspace can only ever have one trial.",
            },
            {
              question: "How do I pay?",
              answer:
                "Through SSLCOMMERZ hosted checkout, in BDT, from the billing portal. The portal shows live prices from the API; the prices on this page are placeholders to be confirmed before launch.",
            },
            {
              question: "Will I be charged automatically every month?",
              answer:
                "No. Subscriptions are one-off paid periods with no automatic recurring charge. When your period ends, your subscription expires unless you choose to buy a new period.",
            },
            {
              question: "When does my subscription start?",
              answer:
                "Only after the payment is verified server-side by the API. A redirect back from the payment page is never proof of payment on its own.",
            },
          ]}
        />
      </section>
    </>
  );
}
