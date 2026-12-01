import type { Metadata } from "next";
import SectionHeading from "@/components/SectionHeading";
import CtaButton from "@/components/CtaButton";
import PricingCard from "@/components/PricingCard";
import FaqAccordion from "@/components/FaqAccordion";
import { PRICING_TIERS, TRIAL_NOTE } from "@/lib/pricing";
import { SITE_URL } from "@/lib/site";

export const metadata: Metadata = {
  title: "Socirova — Create. Schedule. Grow.",
  description:
    "Socirova is an AI-powered social media management platform for creators, small businesses, brands, teams, and agencies. Plan content, schedule posts, and track growth — all in one place.",
  alternates: { canonical: SITE_URL },
  openGraph: {
    title: "Socirova — Create. Schedule. Grow.",
    description:
      "AI-powered social media management for creators, small businesses, brands, teams, and agencies.",
    type: "website",
    siteName: "Socirova",
    url: SITE_URL,
  },
  twitter: {
    card: "summary_large_image",
    title: "Socirova — Create. Schedule. Grow.",
    description:
      "AI-powered social media management for creators, small businesses, brands, teams, and agencies.",
  },
  robots: { index: true, follow: true },
};

const FAQ_ITEMS = [
  {
    question: "How does the free trial work?",
    answer:
      "Every workspace gets one free trial. Start a trial from the billing portal after you create an account and a workspace, and explore Socirova before you pay. A workspace can only ever have one trial.",
  },
  {
    question: "How do I pay?",
    answer:
      "Payments are made through SSLCOMMERZ hosted checkout, in BDT. The billing portal shows the live plan catalog and prices from the API — the prices on this site are placeholders and are confirmed before launch.",
  },
  {
    question: "How do I cancel?",
    answer:
      "Subscriptions are one-off paid periods — there is no automatic recurring charge. When your paid period ends, your subscription simply expires unless you choose to buy a new period. You can stop at any time by not renewing.",
  },
  {
    question: "What happens after my trial ends?",
    answer:
      "When the trial ends, your workspace loses paid access until you choose a plan and complete a verified payment. Your workspace and its content stay in place, and you can upgrade from the billing portal at any time.",
  },
  {
    question: "Which social networks does Socirova support?",
    answer:
      "Socirova is built to connect Facebook, Instagram, LinkedIn, X, TikTok, and YouTube through OAuth. Live social connections and publishing are on the roadmap and coming soon — they are not available yet.",
  },
  {
    question: "When does my subscription actually start?",
    answer:
      "Only after the payment is verified server-side. Socirova never grants access from a checkout redirect alone: the API checks the payment with SSLCOMMERZ (IPN and order validation) and only then activates or renews your subscription. The status page in the billing portal shows the verified result.",
  },
];

const FEATURES = [
  {
    title: "AI content generation",
    body: "Captions, hashtags, and post ideas in your brand voice — drafted in seconds, edited by you.",
    soon: true,
  },
  {
    title: "Composer & calendar",
    body: "Write posts, plan the week at a glance, and keep every brand's content in one calendar.",
    soon: false,
  },
  {
    title: "Scheduling & approvals",
    body: "Schedule posts ahead and send them through an approval workflow before anything goes live.",
    soon: true,
  },
  {
    title: "Social accounts",
    body: "Connect Facebook, Instagram, LinkedIn, X, TikTok, and YouTube in one place, per workspace.",
    soon: true,
  },
  {
    title: "Analytics",
    body: "See engagement, follower growth, and the best time to post — so the next post is better than the last.",
    soon: true,
  },
  {
    title: "Teams & workspaces",
    body: "One workspace per business or brand, with roles for owners and members, so the right people see the right things.",
    soon: false,
  },
];

export default function Home() {
  // JSON-LD: prices in `offers` come from lib/pricing.ts and are
  // placeholders — confirm before launch (see lib/pricing.ts).
  const jsonLd = {
    "@context": "https://schema.org",
    "@graph": [
      {
        "@type": "Organization",
        name: "Socirova",
        url: SITE_URL,
        slogan: "Create. Schedule. Grow.",
      },
      {
        "@type": "SoftwareApplication",
        name: "Socirova",
        applicationCategory: "BusinessApplication",
        operatingSystem: "Web",
        url: SITE_URL,
        description:
          "AI-powered social media management for creators, small businesses, brands, teams, and agencies.",
        offers: PRICING_TIERS.filter((t) => t.priceUsd !== null).map(
          (t) => ({
            "@type": "Offer",
            name: t.name,
            price: t.priceUsd,
            priceCurrency: "USD",
          }),
        ),
      },
    ],
  };

  return (
    <>
      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd) }}
      />

      <section className="hero" aria-labelledby="hero-heading">
        <div>
          <p className="eyebrow">Social media management, simplified</p>
          <h1 id="hero-heading">Create. Schedule. Grow.</h1>
          <p className="hero-sub">
            Socirova is the AI-powered social media manager for creators,
            small businesses, brands, teams, and agencies. Plan content,
            schedule posts, and track growth — all in one place.
          </p>
          <div className="cta-row">
            <CtaButton href="/register">Get started free</CtaButton>
            <CtaButton href="/pricing" variant="secondary">
              See pricing
            </CtaButton>
          </div>
          <p className="muted">{TRIAL_NOTE}</p>
        </div>
        <div
          className="product-visual"
          role="img"
          aria-label="Illustration of the Socirova composer and calendar: a drafted post with hashtags and a week calendar with scheduled days highlighted."
        >
          <div className="visual-window" aria-hidden="true">
            <div className="visual-bar">
              <span className="visual-dot" />
              <span className="visual-dot" />
              <span className="visual-dot" />
            </div>
            <div className="visual-body">
              <div className="visual-post">
                <p className="visual-post-title">New post — draft ready</p>
                <p className="visual-post-text">
                  “Five ways to make Monday feel like a fresh start…”
                </p>
                <div className="visual-tags">
                  <span className="visual-tag">#socialmedia</span>
                  <span className="visual-tag">#contentplan</span>
                  <span className="visual-tag">#socirova</span>
                </div>
              </div>
              <div className="visual-calendar">
                {["M", "T", "W", "T", "F", "S", "S"].map((d, i) => (
                  <span
                    key={`${d}-${i}`}
                    className={
                      i === 0 || i === 2 || i === 4
                        ? "visual-day scheduled"
                        : "visual-day"
                    }
                  >
                    {d}
                  </span>
                ))}
              </div>
            </div>
          </div>
          <p className="visual-caption">
            Draft with AI, schedule on the calendar, grow your audience.
          </p>
        </div>
      </section>

      <section className="bleed bleed-tint">
        <div className="bleed-inner">
          <SectionHeading
            eyebrow="Who it is for"
            title="Built for everyone who posts for a living"
            intro="Whether you run one account or twenty brands, Socirova keeps content, scheduling, and billing in one workspace."
          />
          <div className="audience-strip">
            <span className="audience-chip">Creators</span>
            <span className="audience-chip">Small businesses</span>
            <span className="audience-chip">Brands</span>
            <span className="audience-chip">Marketing teams</span>
            <span className="audience-chip">Agencies</span>
          </div>
        </div>
      </section>

      <section style={{ paddingTop: "3rem" }}>
        <SectionHeading
          eyebrow="Features"
          title="Everything you need to keep posting"
          intro="From the first draft to the published post — and the numbers that show what worked."
        />
        <div className="grid-3">
          {FEATURES.map((f) => (
            <article key={f.title} className="card">
              <h3>
                {f.title}
                {f.soon ? (
                  <span className="coming-soon">Coming soon</span>
                ) : null}
              </h3>
              <p className="muted">{f.body}</p>
            </article>
          ))}
        </div>
        <p>
          <CtaButton href="/features" variant="secondary">
            Explore all features
          </CtaButton>
        </p>
      </section>

      <section className="bleed">
        <div className="bleed-inner">
          <SectionHeading
            eyebrow="How it works"
            title="Three steps from idea to published post"
          />
          <div className="grid-3">
            <article className="card">
              <span className="step-number" aria-hidden="true">
                1
              </span>
              <h3>Connect your accounts</h3>
              <p className="muted">
                Link your social accounts to a workspace — Facebook,
                Instagram, LinkedIn, X, TikTok, and YouTube.{" "}
                <span className="coming-soon">Coming soon</span>
              </p>
            </article>
            <article className="card">
              <span className="step-number" aria-hidden="true">
                2
              </span>
              <h3>Create with AI</h3>
              <p className="muted">
                Draft captions, hashtags, and post ideas in your brand voice,
                then polish them in the composer.{" "}
                <span className="coming-soon">Coming soon</span>
              </p>
            </article>
            <article className="card">
              <span className="step-number" aria-hidden="true">
                3
              </span>
              <h3>Schedule &amp; grow</h3>
              <p className="muted">
                Schedule posts on the calendar, approve them with your team,
                and watch engagement and follower growth in analytics.
              </p>
            </article>
          </div>
        </div>
      </section>

      <section
        className="bleed bleed-accent"
       
      >
        <div className="bleed-inner">
          <div className="grid-2">
            <div>
              <SectionHeading
                eyebrow="AI generation"
                title="Ideas, captions, and hashtags — in your voice"
              />
              <p>
                Tell Socirova what your brand sounds like, and it drafts
                posts to match — captions, hashtags, and fresh post ideas
                when the well runs dry. You always make the final call
                before anything is scheduled.
              </p>
              <p className="muted">
                AI generation is the next module on our roadmap and is coming
                soon — it is not live yet.
              </p>
            </div>
            <div>
              <SectionHeading
                eyebrow="Scheduling & analytics"
                title="Post at the right time, then learn what worked"
              />
              <p>
                Plan the week on the calendar, send posts through approval,
                and check engagement, follower growth, and the best time to
                post — so every week gets a little smarter.
              </p>
              <p className="muted">
                Scheduled publishing and analytics are on the roadmap and
                coming soon.
              </p>
            </div>
          </div>
        </div>
      </section>

      <section style={{ paddingTop: "3rem" }}>
        <SectionHeading
          eyebrow="Pricing"
          title="Simple plans that grow with you"
          intro="Starter, Growth, and Agency — pick the plan that fits the number of accounts, brands, and teammates you manage."
        />
        <div className="plan-grid">
          {PRICING_TIERS.map((tier) => (
            <PricingCard key={tier.name} tier={tier} />
          ))}
        </div>
        <p className="muted">
          Prices shown are placeholders — to be confirmed before launch. The
          live plan catalog and prices in the billing portal always come from
          the API. {TRIAL_NOTE}{" "}
          <CtaButton href="/pricing" variant="secondary">
            Compare all plans
          </CtaButton>
        </p>
      </section>

      <section className="bleed bleed-tint">
        <div className="bleed-inner">
          <SectionHeading
            eyebrow="FAQ"
            title="Frequently asked questions"
          />
          <FaqAccordion items={FAQ_ITEMS} />
        </div>
      </section>

      <section
        className="bleed bleed-dark"
       
        style={{ textAlign: "center" }}
      >
        <div className="bleed-inner">
          <p className="muted">
            Create an account, start your workspace trial, and plan your next
            week of content.
          </p>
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
