import Link from "next/link";

export default function SiteFooter() {
  return (
    <footer className="bg-plum-dark text-white">
      <div className="mx-auto max-w-6xl px-4 py-14 sm:px-6">
        <div className="grid gap-10 md:grid-cols-[1.4fr_1fr_1fr]">
          <div>
            <p className="flex items-center gap-2.5 text-xl font-extrabold tracking-tight">
              <span
                aria-hidden="true"
                className="flex h-9 w-9 items-center justify-center rounded-full bg-lavender text-lg font-extrabold text-plum-dark"
              >
                S
              </span>
              Socirova
            </p>
            <p className="mt-3 font-bold text-lavender">Create. Schedule. Grow.</p>
            <p className="mt-2 max-w-sm text-sm leading-relaxed text-white/70">
              AI-powered social media management for creators, small
              businesses, brands, teams, and agencies.
            </p>
          </div>
          <nav aria-label="Footer">
            <p className="text-sm font-extrabold tracking-wide text-lavender uppercase">
              Product
            </p>
            <ul className="mt-4 space-y-2.5 text-sm font-medium">
              <li>
                <Link href="/features" className="text-white/80 transition hover:text-white">
                  Features
                </Link>
              </li>
              <li>
                <Link href="/pricing" className="text-white/80 transition hover:text-white">
                  Pricing
                </Link>
              </li>
              <li>
                <Link href="/about" className="text-white/80 transition hover:text-white">
                  About
                </Link>
              </li>
              <li>
                <Link href="/app/billing/plans" className="text-white/80 transition hover:text-white">
                  Billing portal
                </Link>
              </li>
            </ul>
          </nav>
          <nav aria-label="Support and legal">
            <p className="text-sm font-extrabold tracking-wide text-lavender uppercase">
              Support &amp; legal
            </p>
            <ul className="mt-4 space-y-2.5 text-sm font-medium">
              <li>
                <Link href="/contact" className="text-white/80 transition hover:text-white">
                  Contact
                </Link>
              </li>
              <li>
                <Link href="/privacy" className="text-white/80 transition hover:text-white">
                  Privacy
                </Link>
              </li>
              <li>
                <Link href="/terms" className="text-white/80 transition hover:text-white">
                  Terms
                </Link>
              </li>
              <li>
                <Link href="/login" className="text-white/80 transition hover:text-white">
                  Log in
                </Link>
              </li>
            </ul>
          </nav>
        </div>
        <div className="mt-12 border-t border-white/15 pt-6 text-sm leading-relaxed text-white/60">
          <p>
            Payments are processed by SSLCOMMERZ (sandbox) and verified
            server-side by the API before any subscription is granted — a
            redirect back from the payment page is never proof of payment on
            its own.
          </p>
          <p className="mt-2">© 2026 Socirova. All rights reserved.</p>
        </div>
      </div>
    </footer>
  );
}
