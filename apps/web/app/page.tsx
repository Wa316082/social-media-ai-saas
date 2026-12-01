import type { Metadata } from "next";
import Link from "next/link";
import SectionHeading from "@/components/SectionHeading";
import CtaButton from "@/components/CtaButton";
import PricingCard from "@/components/PricingCard";
import FaqAccordion from "@/components/FaqAccordion";
import FeatureStack from "@/components/FeatureStack";
import HeroRobot from "@/components/HeroRobot";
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

const AUDIENCES = ["Creators", "Small businesses", "Brands", "Marketing teams", "Agencies"];

const STEPS = [
  {
    n: "1",
    title: "Connect your accounts",
    body: "Link your social accounts to a workspace — Facebook, Instagram, LinkedIn, X, TikTok, and YouTube.",
    soon: true,
  },
  {
    n: "2",
    title: "Create with AI",
    body: "Draft captions, hashtags, and post ideas in your brand voice, then polish them in the composer.",
    soon: true,
  },
  {
    n: "3",
    title: "Schedule & grow",
    body: "Schedule posts on the calendar, approve them with your team, and watch engagement and follower growth in analytics.",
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

      {/* HERO — lilac world, watermark word behind, robot left, text right */}
      <section
        className="relative overflow-hidden pt-10 pb-28 sm:pt-14"
        aria-labelledby="hero-heading"
      >
        <div className="hero-watermark" aria-hidden="true">
          Socirova
        </div>
        <div className="relative z-10 mx-auto grid max-w-6xl items-center gap-10 px-4 sm:px-6 lg:grid-cols-[45%_55%]">
          <div className="relative mx-auto w-full max-w-[420px] lg:mx-0">
            <div
              className="sunburst absolute inset-0 -z-10 scale-110"
              aria-hidden="true"
            />
            <HeroRobot />
          </div>
          <div>
            <p className="inline-block rounded-full bg-white/70 px-4 py-1.5 text-xs font-bold tracking-wide text-plum-dark uppercase">
              Social media management, simplified
            </p>
            <h1
              id="hero-heading"
              className="mt-5 text-5xl leading-[1.05] font-extrabold tracking-tight text-plum-dark sm:text-6xl lg:text-7xl"
            >
              Create. Schedule.
              <br />
              <span className="text-purple">Grow.</span>
            </h1>
            <p className="mt-5 max-w-md text-base leading-relaxed font-medium text-plum-mid">
              Socirova is the AI-powered social media manager for creators,
              small businesses, brands, teams, and agencies. Plan content,
              schedule posts, and track growth — all in one place.
            </p>
            <div className="mt-7 flex flex-wrap items-center gap-3">
              <CtaButton href="/register">Get started free</CtaButton>
              <Link
                href="/features"
                className="group inline-flex min-h-11 items-center gap-3 rounded-full border border-plum/25 bg-white/40 py-2 pr-6 pl-2 text-sm font-bold text-plum transition hover:border-plum hover:bg-white"
              >
                <span
                  aria-hidden="true"
                  className="flex h-8 w-8 items-center justify-center rounded-full bg-plum-dark text-white transition group-hover:bg-plum"
                >
                  ▶
                </span>
                See how it works
              </Link>
            </div>
            <p className="mt-4 text-sm font-medium text-plum-mid">{TRIAL_NOTE}</p>
          </div>
        </div>
      </section>

      {/* OUR DIFFERENCE — white dome arch overlapping the hero */}
      <section className="arch-dome relative z-20 -mt-20 bg-paper pt-16 pb-14 sm:pt-24">
        <div className="mx-auto max-w-6xl px-4 text-center sm:px-6">
          <p className="inline-block rounded-full bg-lilac px-4 py-1.5 text-xs font-bold tracking-wide text-plum-dark uppercase">
            Our Difference
          </p>
          <h2 className="mx-auto mt-4 max-w-2xl text-3xl leading-[1.1] font-extrabold tracking-tight text-plum-dark sm:text-5xl">
            What makes Socirova
            <br />
            different
          </h2>
          <p className="mx-auto mt-4 max-w-xl text-base leading-relaxed font-medium text-plum-mid">
            One workspace for everything — the draft, the calendar, the
            approval, and the numbers that show what worked.
          </p>
        </div>
        <div className="mx-auto mt-12 max-w-6xl px-4 sm:px-6">
          <FeatureStack />
        </div>
      </section>

      {/* WHO IT IS FOR */}
      <section className="bg-paper py-16">
        <div className="mx-auto max-w-6xl px-4 sm:px-6">
          <SectionHeading
            align="center"
            eyebrow="Who it is for"
            title="Built for everyone who posts for a living"
            intro="Whether you run one account or twenty brands, Socirova keeps content, scheduling, and billing in one workspace."
          />
          <div className="mt-8 flex flex-wrap justify-center gap-2.5">
            {AUDIENCES.map((a) => (
              <span
                key={a}
                className="rounded-full bg-lilac px-5 py-2.5 text-sm font-bold text-plum-dark"
              >
                {a}
              </span>
            ))}
          </div>
        </div>
      </section>

      {/* HOW IT WORKS */}
      <section className="bg-lilac py-16">
        <div className="mx-auto max-w-6xl px-4 sm:px-6">
          <SectionHeading
            align="center"
            eyebrow="How it works"
            title="Three steps from idea to published post"
          />
          <div className="mt-10 grid gap-5 md:grid-cols-3">
            {STEPS.map((s) => (
              <article key={s.n} className="rounded-[24px] bg-white p-7 shadow-sm">
                <span
                  aria-hidden="true"
                  className="flex h-11 w-11 items-center justify-center rounded-full bg-lilac-deep text-lg font-extrabold text-plum-dark"
                >
                  {s.n}
                </span>
                <h3 className="mt-5 text-lg font-extrabold text-plum-dark">
                  {s.title}
                </h3>
                <p className="mt-2 text-sm leading-relaxed font-medium text-plum-mid">
                  {s.body}{" "}
                  {s.soon ? (
                    <span className="inline-block rounded-full bg-lilac px-2.5 py-0.5 text-xs font-bold text-plum-dark">
                      Coming soon
                    </span>
                  ) : null}
                </p>
              </article>
            ))}
          </div>
        </div>
      </section>

      {/* AI + SCHEDULING */}
      <section className="bg-paper py-16">
        <div className="mx-auto grid max-w-6xl gap-5 px-4 sm:px-6 md:grid-cols-2">
          <article className="rounded-[24px] bg-lilac p-8">
            <p className="inline-block rounded-full bg-white px-3 py-1 text-xs font-bold tracking-wide text-plum-dark uppercase">
              AI generation
            </p>
            <h2 className="mt-4 text-2xl leading-tight font-extrabold text-plum-dark">
              Ideas, captions, and hashtags — in your voice
            </h2>
            <p className="mt-3 text-sm leading-relaxed font-medium text-plum-mid">
              Tell Socirova what your brand sounds like, and it drafts posts
              to match — captions, hashtags, and fresh post ideas when the
              well runs dry. You always make the final call before anything is
              scheduled.
            </p>
            <p className="mt-3 text-sm font-bold text-plum-dark">
              AI generation is the next module on our roadmap and is coming
              soon — it is not live yet.
            </p>
          </article>
          <article className="rounded-[24px] bg-cyan/70 p-8">
            <p className="inline-block rounded-full bg-white px-3 py-1 text-xs font-bold tracking-wide text-plum-dark uppercase">
              Scheduling &amp; analytics
            </p>
            <h2 className="mt-4 text-2xl leading-tight font-extrabold text-plum-dark">
              Post at the right time, then learn what worked
            </h2>
            <p className="mt-3 text-sm leading-relaxed font-medium text-plum-mid">
              Plan the week on the calendar, send posts through approval, and
              check engagement, follower growth, and the best time to post —
              so every week gets a little smarter.
            </p>
            <p className="mt-3 text-sm font-bold text-plum-dark">
              Scheduled publishing and analytics are on the roadmap and coming
              soon.
            </p>
          </article>
        </div>
      </section>

      {/* PRICING PREVIEW */}
      <section className="bg-lilac py-16">
        <div className="mx-auto max-w-6xl px-4 sm:px-6">
          <SectionHeading
            align="center"
            eyebrow="Pricing"
            title="Simple plans that grow with you"
            intro="Starter, Growth, and Agency — pick the plan that fits the number of accounts, brands, and teammates you manage."
          />
          <div className="mt-10 grid gap-5 md:grid-cols-3">
            {PRICING_TIERS.map((tier) => (
              <PricingCard key={tier.name} tier={tier} />
            ))}
          </div>
          <p className="mx-auto mt-6 max-w-2xl text-center text-sm font-medium text-plum-mid">
            Prices shown are placeholders — to be confirmed before launch. The
            live plan catalog and prices in the billing portal always come from
            the API. {TRIAL_NOTE}
          </p>
          <p className="mt-5 text-center">
            <CtaButton href="/pricing" variant="secondary">
              Compare all plans
            </CtaButton>
          </p>
        </div>
      </section>

      {/* FAQ */}
      <section className="bg-paper py-16">
        <div className="mx-auto max-w-3xl px-4 sm:px-6">
          <SectionHeading
            align="center"
            eyebrow="FAQ"
            title="Frequently asked questions"
          />
          <div className="mt-8">
            <FaqAccordion items={FAQ_ITEMS} />
          </div>
        </div>
      </section>

      {/* FINAL CTA */}
      <section className="bg-paper pb-20">
        <div className="mx-auto max-w-6xl px-4 sm:px-6">
          <div className="rounded-[32px] bg-plum-dark px-6 py-14 text-center shadow-xl shadow-plum/20 sm:px-12">
            <h2 className="mx-auto max-w-xl text-3xl leading-[1.1] font-extrabold tracking-tight text-white sm:text-4xl">
              Ready to post like it&apos;s your job? It is.
            </h2>
            <p className="mx-auto mt-4 max-w-md text-base font-medium text-white/75">
              Create an account, start your workspace trial, and plan your
              next week of content.
            </p>
            <div className="mt-8 flex flex-wrap justify-center gap-3">
              <Link
                href="/register"
                className="group inline-flex min-h-11 items-center gap-3 rounded-full bg-white py-2 pr-2 pl-6 text-sm font-bold text-plum-dark transition hover:bg-lilac"
              >
                Get started free
                <span
                  aria-hidden="true"
                  className="flex h-8 w-8 items-center justify-center rounded-full bg-lilac text-plum-dark transition group-hover:bg-white"
                >
                  →
                </span>
              </Link>
              <Link
                href="/pricing"
                className="inline-flex min-h-11 items-center justify-center rounded-full border border-white/40 px-6 py-3 text-sm font-bold text-white transition hover:border-white hover:bg-white/10"
              >
                See pricing
              </Link>
            </div>
          </div>
        </div>
      </section>
    </>
  );
}
