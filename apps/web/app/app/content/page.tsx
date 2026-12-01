"use client";

import Link from "next/link";
import { useRequireLogin } from "@/lib/auth";

/**
 * Content & scheduling (Module 7) — an honest placeholder, not a fake
 * product. There is no composer, no calendar and no scheduled posts
 * until the content (docs 6.1), AI (6.2) and scheduling/publishing
 * (7.2) modules land. This page says that plainly instead of showing
 * invented drafts or a fake editor.
 */
export default function ContentPage() {
  const user = useRequireLogin();

  if (!user) {
    return (
      <div className="py-8 text-center">
        <p className="text-sm font-bold text-plum-mid">Checking your login…</p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          Content &amp; scheduling
        </h1>
        <p className="mt-2 max-w-2xl text-sm font-bold text-plum-mid">
          Drafts, AI captions and scheduling arrive with the content and AI
          modules. There is nothing here yet — and nothing faked to fill
          the space.
        </p>
      </header>

      <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
        <h2 className="text-xl font-extrabold text-plum-dark">
          What&apos;s coming
        </h2>
        <ul className="mt-3 list-disc space-y-1.5 pl-5 text-sm font-medium text-plum-mid">
          <li>
            A post composer with drafts, revisions and approvals — so a
            post can be reviewed before it ever goes out.
          </li>
          <li>
            AI captions and image ideas, metered against your plan&apos;s
            credits.
          </li>
          <li>
            A schedule and calendar: pick a time per network and let
            Socirova publish for you.
          </li>
        </ul>
        <div className="mt-6 flex flex-wrap gap-2">
          <button
            type="button"
            disabled
            className="inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50"
          >
            Create a post
          </button>
          <Link
            href="/app/accounts"
            className="inline-flex min-h-11 items-center justify-center rounded-full bg-white px-5 py-2.5 text-sm font-bold text-plum-dark shadow-sm transition hover:bg-lilac-deep"
          >
            Connect social accounts first
          </Link>
        </div>
      </section>

      <p className="text-sm font-medium text-plum-mid">
        <Link href="/app/dashboard" className="font-bold text-purple underline">
          Back to dashboard
        </Link>
      </p>
    </div>
  );
}
