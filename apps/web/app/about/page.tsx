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

const STEPS = [
  {
    title: "Create an account",
    body: "and a workspace for your business or brand.",
  },
  {
    title: "Start your free trial",
    body: "(one per workspace) or pick a plan — Starter, Growth, or Agency.",
  },
  {
    title: "Pay through SSLCOMMERZ",
    body: "hosted checkout in the billing portal.",
  },
  {
    title: "Your subscription starts only after verification:",
    body: "the API confirms the payment server-side (IPN and order validation) before any access is granted. A redirect back from the payment page is never proof of payment on its own.",
  },
  {
    title: "Create, schedule, and grow",
    body: "— with AI drafts, a calendar, approvals, and analytics as they arrive.",
  },
];

export default function AboutPage() {
  return (
    <>
      <section className="bg-lilac pt-12 pb-14">
        <div className="mx-auto max-w-3xl px-4 sm:px-6">
          <p className="inline-block rounded-full bg-white px-4 py-1.5 text-xs font-bold tracking-wide text-plum-dark uppercase">
            About
          </p>
          <h1 className="mt-4 text-4xl leading-[1.08] font-extrabold tracking-tight text-plum-dark sm:text-5xl">
            About Socirova
          </h1>
          <p className="mt-4 text-lg leading-relaxed font-medium text-plum-mid">
            Socirova is a multi-tenant, AI-powered social media management
            platform. One place to create content, schedule it, and watch your
            audience grow.
          </p>
          <p className="mt-4 text-base leading-relaxed font-medium text-plum-mid">
            Socirova is built for the people who keep social media running:
            creators, small businesses, brands, marketing teams, and agencies.
            A customer signs in, manages one or more workspaces — one per
            business or brand — creates and schedules content, collaborates
            with teammates, and pays according to a subscription plan.
          </p>
          <p className="mt-4 text-base leading-relaxed font-medium text-plum-mid">
            The platform is run from a separate Super Admin panel, where plans,
            pricing, entitlements, business rules, and payments are controlled.
            Platform staff and customer workspace members are kept strictly
            separate: staff privileges never bypass a workspace&apos;s own
            ownership checks.
          </p>
        </div>
      </section>

      <section className="bg-paper py-16">
        <div className="mx-auto max-w-3xl px-4 sm:px-6">
          <SectionHeading
            eyebrow="Mission"
            title="Less time juggling tools, more time making content"
          />
          <p className="mt-4 text-base leading-relaxed font-medium text-plum-mid">
            Posting consistently across five or six networks is a job in
            itself. Socirova exists to take the busywork out of it: draft
            with AI, plan on a calendar, approve with your team, and know
            what worked — without switching between a dozen tabs and
            spreadsheets.
          </p>
        </div>
      </section>

      <section className="bg-lilac py-16">
        <div className="mx-auto max-w-6xl px-4 sm:px-6">
          <SectionHeading
            eyebrow="Who it is for"
            title="One workspace per brand, room for the whole team"
          />
          <div className="mt-8 grid gap-5 md:grid-cols-2">
            <article className="rounded-[24px] bg-white p-7 shadow-sm">
              <h3 className="text-lg font-extrabold text-plum-dark">
                Creators &amp; small businesses
              </h3>
              <p className="mt-2 text-sm leading-relaxed font-medium text-plum-mid">
                Plan a week of posts in one sitting, keep every channel in
                sync, and start with a free trial — one per workspace.
              </p>
            </article>
            <article className="rounded-[24px] bg-white p-7 shadow-sm">
              <h3 className="text-lg font-extrabold text-plum-dark">
                Brands, teams &amp; agencies
              </h3>
              <p className="mt-2 text-sm leading-relaxed font-medium text-plum-mid">
                Separate workspaces per brand, roles for owners and members,
                and an approval workflow so nothing goes live unreviewed.
              </p>
            </article>
          </div>
        </div>
      </section>

      <section className="bg-paper py-16">
        <div className="mx-auto max-w-3xl px-4 sm:px-6">
          <SectionHeading
            eyebrow="How it works"
            title="Create, schedule, grow — and pay only when verified"
          />
          <ol className="mt-8 space-y-4">
            {STEPS.map((s, i) => (
              <li key={s.title} className="flex gap-4">
                <span
                  aria-hidden="true"
                  className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-lilac-deep text-sm font-extrabold text-plum-dark"
                >
                  {i + 1}
                </span>
                <p className="pt-1 text-base leading-relaxed font-medium text-plum-mid">
                  <strong className="font-bold text-plum-dark">{s.title}</strong>{" "}
                  {s.body}
                </p>
              </li>
            ))}
          </ol>
          <p className="mt-6 text-sm font-medium text-plum-mid">
            Subscriptions are one-off paid periods. There is no automatic
            recurring charge: when a period ends, you simply choose whether
            to buy a new one.
          </p>
        </div>
      </section>

      <section className="bg-lilac py-16">
        <div className="mx-auto max-w-3xl px-4 sm:px-6">
          <SectionHeading
            eyebrow="Roadmap"
            title="What is live today — and what is next"
          />
          <p className="mt-4 text-base leading-relaxed font-medium text-plum-mid">
            <strong className="font-bold text-plum-dark">Live today:</strong>{" "}
            accounts and workspaces, the plan catalog, subscriptions with a
            free trial, SSLCOMMERZ payments with server-side verification,
            renewals, receipts, and the billing portal (plans, checkout, and
            payment status).
          </p>
          <p className="mt-3 text-base leading-relaxed font-medium text-plum-mid">
            <strong className="font-bold text-plum-dark">Coming soon:</strong>{" "}
            AI content generation and metering, and social OAuth with
            scheduled publishing and analytics. These modules are next on the
            roadmap — they are not live yet, and this site will say so
            wherever they are mentioned.
          </p>
          <div className="mt-8 flex flex-wrap gap-3">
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
