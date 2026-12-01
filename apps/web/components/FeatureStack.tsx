"use client";

import { useState } from "react";

/**
 * Feature stack — the Dribbble reference's four full-width horizontal
 * strips, stacked flush with no gaps. Rows 1–3 are solid pastel strips;
 * the expanded row is a taller white card with a two-column inside
 * (heading + italic body on the left, a small CSS mini-dashboard on the
 * right). Clicking a strip expands it; only one row is expanded at a time.
 * No invented stats anywhere — titles and body copy only.
 */
const ROWS = [
  {
    id: "ai",
    stripBg: "bg-lilac-deep",
    title: "AI captions & hashtags that sound like your brand",
    heading: "AI captions & hashtags that sound like your brand",
    body: "Tell Socirova how your brand sounds, and it drafts captions, hashtags, and post ideas to match — in seconds, not hours.",
    body2: "Every draft is yours to edit before it is scheduled. AI proposes; you decide what goes out.",
    body3: "No more staring at a blank composer when the posting calendar is already full.",
    soon: true,
    visual: "ai" as const,
  },
  {
    id: "analytics",
    stripBg: "bg-cyan",
    title: "Know your audience with analytics",
    heading: "Know your audience with analytics",
    body: "See engagement, follower growth, and the best time to post — so the next post is better than the last.",
    body2: "The numbers sit next to the calendar, not in a separate report you never open.",
    body3: "Each week of content is informed by the last one, not by guesswork.",
    soon: true,
    visual: "analytics" as const,
  },
  {
    id: "schedule",
    stripBg: "bg-mint",
    title: "Schedule everywhere, publish on time",
    heading: "Schedule everywhere, publish on time",
    body: "Plan the week on the calendar and schedule posts across Facebook, Instagram, LinkedIn, X, TikTok, and YouTube.",
    body2: "One workspace per brand keeps every campaign separate — nothing posts to the wrong account.",
    body3: "Set it once, and the week runs itself while you make the next thing.",
    soon: true,
    visual: "schedule" as const,
  },
  {
    id: "teams",
    stripBg: "bg-white",
    title: "Teams & approvals, without the chaos",
    heading: "Teams & approvals, without the chaos",
    body: "Send posts through an approval workflow before anything goes live — teammates review, suggest changes, and approve.",
    body2: "Owners control billing and administration; members see only what their role permits.",
    body3: "Nothing publishes by accident, and nobody has to chase approvals in a chat thread.",
    soon: true,
    visual: "teams" as const,
  },
];

function MiniVisual({ kind }: { kind: (typeof ROWS)[number]["visual"] }) {
  if (kind === "analytics") {
    return (
      <div className="rounded-2xl bg-lilac p-4" aria-hidden="true">
        <p className="text-xs font-extrabold tracking-wide text-plum-dark uppercase">
          This week
        </p>
        <div className="mt-3 flex items-end gap-2">
          {[42, 68, 50, 86, 64, 96, 74].map((h, i) => (
            <div
              key={i}
              className="w-full rounded-t-lg bg-purple"
              style={{ height: `${h}px` }}
            />
          ))}
        </div>
        <div className="mt-3 flex justify-between text-xs font-bold text-plum-mid">
          <span>Engagement up</span>
          <span>Best time: 6 pm</span>
        </div>
      </div>
    );
  }
  if (kind === "schedule") {
    return (
      <div className="rounded-2xl bg-lilac p-4" aria-hidden="true">
        <p className="text-xs font-extrabold tracking-wide text-plum-dark uppercase">
          This week
        </p>
        <div className="mt-3 grid grid-cols-7 gap-1.5 text-center text-xs font-bold">
          {["M", "T", "W", "T", "F", "S", "S"].map((d, i) => (
            <span
              key={`${d}-${i}`}
              className={`rounded-lg py-2 ${
                i === 0 || i === 2 || i === 4
                  ? "bg-mint-deep text-white"
                  : "bg-white text-plum-dark"
              }`}
            >
              {d}
            </span>
          ))}
        </div>
        <p className="mt-3 rounded-xl bg-white px-3 py-2 text-xs font-bold text-plum-dark">
          ✓ 3 posts scheduled — Mon, Wed, Fri
        </p>
      </div>
    );
  }
  if (kind === "teams") {
    return (
      <div className="space-y-2.5 rounded-2xl bg-lilac p-4" aria-hidden="true">
        <p className="text-xs font-extrabold tracking-wide text-plum-dark uppercase">
          Awaiting approval
        </p>
        {[
          { who: "Maya", text: "Monday launch post", ok: true },
          { who: "Rafi", text: "Product teaser", ok: false },
        ].map((r) => (
          <div key={r.who} className="flex items-center justify-between rounded-xl bg-white px-3 py-2.5">
            <div>
              <p className="text-sm font-bold text-plum-dark">{r.text}</p>
              <p className="text-xs font-medium text-plum-mid">by {r.who}</p>
            </div>
            <span
              className={`rounded-full px-3 py-1 text-xs font-bold ${
                r.ok ? "bg-mint text-plum-dark" : "bg-lilac-deep text-plum-dark"
              }`}
            >
              {r.ok ? "Approved" : "Review"}
            </span>
          </div>
        ))}
      </div>
    );
  }
  // ai
  return (
    <div className="rounded-2xl bg-lilac p-4" aria-hidden="true">
      <p className="text-xs font-extrabold tracking-wide text-plum-dark uppercase">
        Draft ready
      </p>
      <p className="mt-3 rounded-xl bg-white px-3 py-2.5 text-sm font-medium text-plum-dark italic">
        “Five ways to make Monday feel like a fresh start…”
      </p>
      <div className="mt-3 flex flex-wrap gap-1.5">
        {["#socialmedia", "#contentplan", "#socirova"].map((t) => (
          <span key={t} className="rounded-full bg-lavender px-2.5 py-1 text-xs font-bold text-plum-dark">
            {t}
          </span>
        ))}
      </div>
    </div>
  );
}

export default function FeatureStack() {
  // Row 4 (teams & approvals) starts expanded, like the reference.
  const [openId, setOpenId] = useState<string>("teams");

  return (
    <div className="mx-auto w-full max-w-3xl">
      {ROWS.map((row) => {
        const open = openId === row.id;
        if (!open) {
          return (
            <button
              key={row.id}
              type="button"
              onClick={() => setOpenId(row.id)}
              aria-expanded={false}
              className={`strip block w-full px-6 py-4 text-left text-base font-bold text-plum-dark transition hover:brightness-95 sm:px-7 sm:text-lg ${row.stripBg}`}
            >
              {row.title}
            </button>
          );
        }
        return (
          <div key={row.id} className="strip-card bg-white shadow-sm">
            <button
              type="button"
              onClick={() => setOpenId(row.id)}
              aria-expanded={true}
              className="block w-full px-6 pt-5 text-left text-base font-bold text-plum-dark sm:px-7 sm:text-lg"
            >
              {row.title}
            </button>
            <div className="grid gap-6 px-6 pt-4 pb-7 sm:px-7 md:grid-cols-[55%_1fr]">
              <div>
                <h3 className="text-xl leading-snug font-bold text-plum-dark">
                  {row.heading}
                </h3>
                <p className="mt-3 text-sm leading-relaxed font-medium text-plum-mid italic">
                  {row.body}
                </p>
                <p className="mt-2 text-sm leading-relaxed font-medium text-plum-mid italic">
                  {row.body2}
                </p>
                <p className="mt-2 text-sm leading-relaxed font-medium text-plum-mid italic">
                  {row.body3}
                </p>
                {row.soon ? (
                  <p className="mt-4 inline-block rounded-full bg-lilac px-3 py-1 text-xs font-bold text-plum-dark">
                    Coming soon
                  </p>
                ) : null}
              </div>
              <MiniVisual kind={row.visual} />
            </div>
          </div>
        );
      })}
    </div>
  );
}
