import type { Metadata } from "next";
import SectionHeading from "@/components/SectionHeading";
import CtaButton from "@/components/CtaButton";
import { SITE_URL } from "@/lib/site";

export const metadata: Metadata = {
  title: "Features",
  description:
    "Socirova features: AI content generation, composer and calendar, scheduling with approvals, social accounts, analytics, teams and workspaces, and billing with subscriptions.",
  alternates: { canonical: `${SITE_URL}/features` },
  openGraph: {
    title: "Features | Socirova",
    description:
      "AI content generation, composer and calendar, scheduling with approvals, social accounts, analytics, teams and workspaces, and billing.",
    type: "website",
    siteName: "Socirova",
    url: `${SITE_URL}/features`,
  },
  twitter: {
    card: "summary",
    title: "Features | Socirova",
    description:
      "AI content generation, composer and calendar, scheduling with approvals, social accounts, analytics, teams and workspaces, and billing.",
  },
  robots: { index: true, follow: true },
};

const SECTIONS = [
  {
    title: "AI content generation",
    soon: true,
    body: "Socirova drafts captions, hashtags, and post ideas in your brand voice, so a blank page never slows you down. You review and edit every draft before it is scheduled — AI proposes, you decide.",
    helps: "Helps creators and small teams who post every day but never have enough hours to write.",
    bg: "bg-lilac-deep/60",
  },
  {
    title: "Composer & calendar",
    soon: false,
    body: "Write posts in the composer and see the whole week at a glance on the calendar. Every brand gets its own workspace, so content for different businesses never gets mixed up.",
    helps: "Helps anyone juggling more than one account or brand keep the plan visible.",
    bg: "bg-white",
  },
  {
    title: "Scheduling & approvals",
    soon: true,
    body: "Schedule posts ahead of time and send them through an approval workflow before anything goes live. Teammates review, suggest changes, and approve — nothing publishes by accident.",
    helps: "Helps teams and agencies where more than one person touches a post before it goes out.",
    bg: "bg-cyan/60",
  },
  {
    title: "Social accounts",
    soon: true,
    body: "Connect Facebook, Instagram, LinkedIn, X, TikTok, and YouTube to a workspace through OAuth, and manage them all from one place instead of logging in and out of six apps.",
    helps: "Helps brands and agencies that publish the same campaign across several networks.",
    bg: "bg-white",
  },
  {
    title: "Analytics",
    soon: true,
    body: "Track engagement, follower growth, and the best time to post, so each week of content is informed by the last one — not by guesswork.",
    helps: "Helps small businesses and creators who want to know what is actually working.",
    bg: "bg-mint/60",
  },
  {
    title: "Teams & workspaces",
    soon: false,
    body: "One workspace per business or brand, with roles for workspace owners and members. Owners control billing and administration; members use the features they are permitted to use — nothing more.",
    helps: "Helps agencies keep client brands separate and teams keep access tidy.",
    bg: "bg-white",
  },
  {
    title: "Billing & subscriptions",
    soon: false,
    body: "Plans with clear entitlements — social accounts, brands, team members, scheduled posts, AI credits, storage, and approvals. Pay through SSLCOMMERZ, start a free trial (one per workspace), renew a period, and view receipts and payment history in the billing portal. Access is granted only after the payment is verified server-side.",
    helps: "Helps every customer pay, renew, and check their subscription without emailing support.",
    bg: "bg-lilac-deep/60",
  },
];

export default function FeaturesPage() {
  return (
    <>
      <section className="bg-lilac pt-12 pb-14">
        <div className="mx-auto max-w-3xl px-4 sm:px-6">
          <h1 className="text-4xl leading-[1.08] font-extrabold tracking-tight text-plum-dark sm:text-5xl">
            Features
          </h1>
          <p className="mt-4 text-lg leading-relaxed font-medium text-plum-mid">
            Everything Socirova does — and an honest note where a feature is
            still on the way. Features marked “coming soon” are on the roadmap
            and are not live yet.
          </p>
        </div>
      </section>
      <section className="bg-paper py-14">
        <div className="mx-auto max-w-3xl space-y-5 px-4 sm:px-6">
          {SECTIONS.map((section) => (
            <article key={section.title} className={`rounded-[24px] p-7 shadow-sm ${section.bg}`}>
              <h2 className="flex flex-wrap items-center gap-3 text-xl font-extrabold text-plum-dark">
                {section.title}
                {section.soon ? (
                  <span className="rounded-full bg-lilac px-3 py-1 text-xs font-bold text-plum-dark">
                    Coming soon
                  </span>
                ) : null}
              </h2>
              <p className="mt-3 text-base leading-relaxed font-medium text-plum-mid">
                {section.body}
              </p>
              <p className="mt-3 text-sm leading-relaxed font-medium text-plum-mid">
                <strong className="font-bold text-plum-dark">Who it helps:</strong>{" "}
                {section.helps}
              </p>
            </article>
          ))}
        </div>
      </section>
      <section className="bg-paper pb-20">
        <div className="mx-auto max-w-6xl px-4 sm:px-6">
          <div className="rounded-[32px] bg-plum-dark px-6 py-14 text-center shadow-xl shadow-plum/20 sm:px-12">
            <p className="inline-block rounded-full bg-lavender px-4 py-1.5 text-xs font-bold tracking-wide text-plum-dark uppercase">
              Get started
            </p>
            <h2 className="mx-auto mt-4 max-w-xl text-3xl leading-[1.1] font-extrabold tracking-tight text-white sm:text-4xl">
              Try Socirova with a free workspace trial
            </h2>
            <div className="mt-8 flex flex-wrap justify-center gap-3">
              <CtaButton href="/register">Get started free</CtaButton>
              <CtaButton href="/pricing" variant="secondary">
                See pricing
              </CtaButton>
            </div>
          </div>
        </div>
      </section>
    </>
  );
}
