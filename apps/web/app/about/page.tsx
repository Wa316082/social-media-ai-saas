import type { Metadata } from "next";
import SectionHeading from "@/components/SectionHeading";
import CtaButton from "@/components/CtaButton";
import { SITE_URL } from "@/lib/site";

export const metadata: Metadata = {
  title: "About Socirova",
  description:
    "What Socirova is, who it is for, and how it works — AI-powered social media management for creators, small businesses, brands, teams, and agencies.",
  alternates: { canonical: `${SITE_URL}/about` },
  openGraph: {
    title: "About Socirova",
    description:
      "What Socirova is, who it is for, and how it works — AI-powered social media management.",
    type: "website",
    siteName: "Socirova",
    url: `${SITE_URL}/about`,
  },
  twitter: {
    card: "summary",
    title: "About Socirova",
    description:
      "What Socirova is, who it is for, and how it works — AI-powered social media management.",
  },
  robots: { index: true, follow: true },
};

export default function AboutPage() {
  return (
    <>
      <section style={{ paddingTop: "3rem" }}>
        <p className="eyebrow">About</p>
        <h1>About Socirova</h1>
        <p className="section-intro">
          Socirova is a multi-tenant, AI-powered social media management
          platform. One place to create content, schedule it, and watch your
          audience grow.
        </p>
        <p>
          Socirova is built for the people who keep social media running:
          creators, small businesses, brands, marketing teams, and agencies.
          A customer signs in, manages one or more workspaces — one per
          business or brand — creates and schedules content, collaborates
          with teammates, and pays according to a subscription plan.
        </p>
        <p>
          The platform is run from a separate Super Admin panel, where plans,
          pricing, entitlements, business rules, and payments are controlled.
          Platform staff and customer workspace members are kept strictly
          separate: staff privileges never bypass a workspace&apos;s own
          ownership checks.
        </p>
      </section>

      <section className="bleed bleed-tint">
        <div className="bleed-inner">
          <SectionHeading
            eyebrow="Mission"
            title="Less time juggling tools, more time making content"
          />
          <p>
            Posting consistently across five or six networks is a job in
            itself. Socirova exists to take the busywork out of it: draft
            with AI, plan on a calendar, approve with your team, and know
            what worked — without switching between a dozen tabs and
            spreadsheets.
          </p>
        </div>
      </section>

      <section style={{ paddingTop: "3rem" }}>
        <SectionHeading
          eyebrow="Who it is for"
          title="One workspace per brand, room for the whole team"
        />
        <div className="grid-2">
          <article className="card">
            <h3>Creators &amp; small businesses</h3>
            <p className="muted">
              Plan a week of posts in one sitting, keep every channel in
              sync, and start with a free trial — one per workspace.
            </p>
          </article>
          <article className="card">
            <h3>Brands, teams &amp; agencies</h3>
            <p className="muted">
              Separate workspaces per brand, roles for owners and members,
              and an approval workflow so nothing goes live unreviewed.
            </p>
          </article>
        </div>
      </section>

      <section className="bleed">
        <div className="bleed-inner">
          <SectionHeading
            eyebrow="How it works"
            title="Create, schedule, grow — and pay only when verified"
          />
          <ol>
            <li>
              <strong>Create an account</strong> and a workspace for your
              business or brand.
            </li>
            <li>
              <strong>Start your free trial</strong> (one per workspace) or
              pick a plan — Starter, Growth, or Agency.
            </li>
            <li>
              <strong>Pay through SSLCOMMERZ</strong> hosted checkout in the
              billing portal.
            </li>
            <li>
              <strong>Your subscription starts only after verification:</strong>{" "}
              the API confirms the payment server-side (IPN and order
              validation) before any access is granted. A redirect back from
              the payment page is never proof of payment on its own.
            </li>
            <li>
              <strong>Create, schedule, and grow</strong> — with AI drafts,
              a calendar, approvals, and analytics as they arrive.
            </li>
          </ol>
          <p className="muted">
            Subscriptions are one-off paid periods. There is no automatic
            recurring charge: when a period ends, you simply choose whether
            to buy a new one.
          </p>
        </div>
      </section>

      <section className="bleed bleed-tint">
        <div className="bleed-inner">
          <SectionHeading
            eyebrow="Roadmap"
            title="What is live today — and what is next"
          />
          <p>
            <strong>Live today:</strong> accounts and workspaces, the plan
            catalog, subscriptions with a free trial, SSLCOMMERZ payments
            with server-side verification, renewals, receipts, and the
            billing portal (plans, checkout, and payment status).
          </p>
          <p>
            <strong>Coming soon:</strong> AI content generation and
            metering, and social OAuth with scheduled publishing and
            analytics. These modules are next on the roadmap — they are not
            live yet, and this site will say so wherever they are mentioned.
          </p>
          <div className="cta-row">
            <CtaButton href="/register">Get started free</CtaButton>
            <CtaButton href="/features" variant="secondary">
              Explore features
            </CtaButton>
          </div>
        </div>
      </section>
    </>
  );
}
