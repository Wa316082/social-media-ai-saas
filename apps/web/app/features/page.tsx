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
  },
  {
    title: "Composer & calendar",
    soon: false,
    body: "Write posts in the composer and see the whole week at a glance on the calendar. Every brand gets its own workspace, so content for different businesses never gets mixed up.",
    helps: "Helps anyone juggling more than one account or brand keep the plan visible.",
  },
  {
    title: "Scheduling & approvals",
    soon: true,
    body: "Schedule posts ahead of time and send them through an approval workflow before anything goes live. Teammates review, suggest changes, and approve — nothing publishes by accident.",
    helps: "Helps teams and agencies where more than one person touches a post before it goes out.",
  },
  {
    title: "Social accounts",
    soon: true,
    body: "Connect Facebook, Instagram, LinkedIn, X, TikTok, and YouTube to a workspace through OAuth, and manage them all from one place instead of logging in and out of six apps.",
    helps: "Helps brands and agencies that publish the same campaign across several networks.",
  },
  {
    title: "Analytics",
    soon: true,
    body: "Track engagement, follower growth, and the best time to post, so each week of content is informed by the last one — not by guesswork.",
    helps: "Helps small businesses and creators who want to know what is actually working.",
  },
  {
    title: "Teams & workspaces",
    soon: false,
    body: "One workspace per business or brand, with roles for workspace owners and members. Owners control billing and administration; members use the features they are permitted to use — nothing more.",
    helps: "Helps agencies keep client brands separate and teams keep access tidy.",
  },
  {
    title: "Billing & subscriptions",
    soon: false,
    body: "Plans with clear entitlements — social accounts, brands, team members, scheduled posts, AI credits, storage, and approvals. Pay through SSLCOMMERZ, start a free trial (one per workspace), renew a period, and view receipts and payment history in the billing portal. Access is granted only after the payment is verified server-side.",
    helps: "Helps every customer pay, renew, and check their subscription without emailing support.",
  },
];

export default function FeaturesPage() {
  return (
    <>
      <section style={{ paddingTop: "3rem" }}>
        <h1>Features</h1>
        <p className="hero-sub">
          Everything Socirova does — and an honest note where a feature is
          still on the way. Features marked “coming soon” are on the roadmap
          and are not live yet.
        </p>
      </section>
      {SECTIONS.map((section) => (
        <section key={section.title} className="card">
          <h2>
            {section.title}
            {section.soon ? (
              <span className="coming-soon">Coming soon</span>
            ) : null}
          </h2>
          <p>{section.body}</p>
          <p className="muted">
            <strong>Who it helps:</strong> {section.helps}
          </p>
        </section>
      ))}
      <section className="bleed bleed-dark" style={{ textAlign: "center" }}>
        <div className="bleed-inner">
          <SectionHeading
            eyebrow="Get started"
            title="Try Socirova with a free workspace trial"
          />
          <div className="cta-row" style={{ justifyContent: "center" }}>
            <CtaButton href="/register">Get started free</CtaButton>
            <CtaButton href="/pricing" variant="secondary">
              See pricing
            </CtaButton>
          </div>
        </div>
      </section>
    </>
  );
}
