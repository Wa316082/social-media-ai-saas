import type { Metadata } from "next";
import { SITE_URL } from "@/lib/site";

export const metadata: Metadata = {
  title: "Terms of Service",
  description:
    "Socirova terms of service: trials, subscriptions, payments, cancellation, and acceptable use.",
  alternates: { canonical: `${SITE_URL}/terms` },
  openGraph: {
    title: "Terms of Service | Socirova",
    description:
      "Socirova terms: trials, subscriptions, payments, cancellation, and acceptable use.",
    type: "website",
    siteName: "Socirova",
    url: `${SITE_URL}/terms`,
  },
  twitter: {
    card: "summary",
    title: "Terms of Service | Socirova",
    description:
      "Socirova terms: trials, subscriptions, payments, cancellation, and acceptable use.",
  },
  robots: { index: true, follow: true },
};

// Starting draft, not final legal advice. Review with a lawyer before launch.
export default function TermsPage() {
  return (
    <section className="mx-auto max-w-3xl px-4 py-12 sm:px-6 [&_h1]:text-4xl [&_h1]:leading-[1.08] [&_h1]:font-extrabold [&_h1]:tracking-tight [&_h1]:text-plum-dark [&_h2]:mt-10 [&_h2]:text-2xl [&_h2]:font-extrabold [&_h2]:text-plum-dark [&_li]:leading-relaxed [&_li]:font-medium [&_li]:text-plum-mid [&_p]:mt-3 [&_p]:leading-relaxed [&_p]:font-medium [&_p]:text-plum-mid [&_ul]:mt-3 [&_ul]:list-disc [&_ul]:space-y-2 [&_ul]:pl-5">
      <h1>Terms of Service</h1>
      <p className="text-sm">Last updated: December 2026.</p>

      <h2>1. The service</h2>
      <p>
        Socirova is a multi-tenant social media management platform. You
        create an account, manage one or more workspaces (one per business
        or brand), create and schedule content, and pay according to a
        subscription plan. Some features described on this site — AI content
        generation and social publishing — are on the roadmap and marked
        “coming soon”; they are not part of the service until they are
        released.
      </p>

      <h2>2. Accounts and workspaces</h2>
      <p>
        You are responsible for keeping your sign-in details safe and for
        everything done under your account. Workspace owners control billing
        and administration for their workspace; members may only use the
        features their role permits. You must not use the service to access
        another workspace&apos;s data.
      </p>

      <h2>3. Free trial</h2>
      <p>
        Every workspace gets one free trial. A workspace can only ever have
        one trial. When the trial ends, paid access stops until you choose a
        plan and complete a verified payment. We may change the length or
        availability of trials for new workspaces; existing trials are not
        shortened.
      </p>

      <h2>4. Subscriptions and payment</h2>
      <ul>
        <li>
          Subscriptions are one-off paid periods (monthly or yearly). There
          is no automatic recurring charge.
        </li>
        <li>
          Payments are made through SSLCOMMERZ hosted checkout. Prices
          shown in the billing portal come from the live plan catalog; any
          prices on the marketing pages are placeholders until confirmed.
        </li>
        <li>
          <strong>Verification rule:</strong> access is granted only after
          the API verifies the payment server-side (IPN and order
          validation). A redirect back from the payment page is not proof of
          payment, and no subscription is granted from a checkout redirect
          alone.
        </li>
        <li>
          Receipts issued for payments are payment receipts, not tax
          invoices.
        </li>
      </ul>

      <h2>5. Renewal and cancellation</h2>
      <p>
        When a paid period ends, your subscription expires unless you buy a
        new period — there is nothing to cancel, because nothing renews
        automatically. If you do not renew, you keep your workspace and
        content but lose paid access until you subscribe again. Trial
        periods close immediately when you convert to a paid period.
      </p>

      <h2>6. Acceptable use</h2>
      <p>
        You must use Socirova lawfully and in line with the rules of the
        social platforms you connect. You must not post spam, misleading or
        unlawful content, or content you do not have the right to publish.
        We may suspend or close an account that breaks these terms or
        misuses the service.
      </p>

      <h2>7. Liability and changes</h2>
      <p>
        Socirova is provided as-is. We aim for a reliable service, but we
        cannot guarantee uninterrupted availability or that a social
        platform will accept any particular post. We may change these terms
        or the service from time to time; the version on this page is the
        current one.
      </p>

      <p className="mt-8 rounded-[20px] bg-lilac px-5 py-4 text-sm leading-relaxed font-bold text-plum-dark">
        This is a starting draft, not final legal advice. It should be
        reviewed by a lawyer before launch.
      </p>
    </section>
  );
}
