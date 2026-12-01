import type { Metadata } from "next";
import { SITE_URL } from "@/lib/site";

export const metadata: Metadata = {
  title: "Privacy Policy",
  description:
    "Socirova privacy policy: what data we collect — account, workspace, social tokens, and payments via SSLCOMMERZ — and how it is used.",
  alternates: { canonical: `${SITE_URL}/privacy` },
  openGraph: {
    title: "Privacy Policy | Socirova",
    description:
      "What data Socirova collects and how it is used.",
    type: "website",
    siteName: "Socirova",
    url: `${SITE_URL}/privacy`,
  },
  twitter: {
    card: "summary",
    title: "Privacy Policy | Socirova",
    description: "What data Socirova collects and how it is used.",
  },
  robots: { index: true, follow: true },
};

// Starting draft, not final legal advice. Review with a lawyer before launch.
export default function PrivacyPage() {
  return (
    <section className="mx-auto max-w-3xl px-4 py-12 sm:px-6 [&_h1]:text-4xl [&_h1]:leading-[1.08] [&_h1]:font-extrabold [&_h1]:tracking-tight [&_h1]:text-plum-dark [&_h2]:mt-10 [&_h2]:text-2xl [&_h2]:font-extrabold [&_h2]:text-plum-dark [&_li]:leading-relaxed [&_li]:font-medium [&_li]:text-plum-mid [&_p]:mt-3 [&_p]:leading-relaxed [&_p]:font-medium [&_p]:text-plum-mid [&_ul]:mt-3 [&_ul]:list-disc [&_ul]:space-y-2 [&_ul]:pl-5">
      <h1>Privacy Policy</h1>
      <p className="text-sm">Last updated: December 2026.</p>

      <h2>What we collect</h2>
      <ul>
        <li>
          <strong>Account data:</strong> your name, email address, and
          password (stored hashed) when you register and sign in.
        </li>
        <li>
          <strong>Workspace data:</strong> the workspaces and brands you
          create, your team memberships and roles, and the content you write
          and schedule.
        </li>
        <li>
          <strong>Social account tokens:</strong> when social connections
          are available, the OAuth tokens needed to publish on your behalf
          — stored securely and used only for the actions you request.
        </li>
        <li>
          <strong>Payment data:</strong> payments are processed by
          SSLCOMMERZ. We do not store your card details. We keep the
          payment records the API needs to verify and fulfil your
          subscription: transaction references, amounts, and fulfilment
          status.
        </li>
        <li>
          <strong>Usage data:</strong> basic records of how the service is
          used, for example subscription periods and trial eligibility, so
          we can run the service and enforce plan limits.
        </li>
      </ul>

      <h2>How we use it</h2>
      <p>
        We use your data to provide Socirova: to run your account and
        workspaces, schedule and publish your content, manage your
        subscription and trial, verify payments, and keep the service
        secure. We do not sell your personal data.
      </p>

      <h2>Who we share it with</h2>
      <ul>
        <li>
          <strong>SSLCOMMERZ</strong> — to process payments. Card details go
          to the payment gateway, not to us.
        </li>
        <li>
          <strong>Social platforms</strong> (Facebook, Instagram, LinkedIn,
          X, TikTok, YouTube) — only when you connect an account, and only
          the data needed to publish or read analytics for that account.
        </li>
        <li>
          <strong>Service providers</strong> who host or operate parts of
          Socirova on our behalf, under contract.
        </li>
      </ul>

      <h2>Your choices</h2>
      <p>
        You can disconnect a social account at any time, which stops future
        publishing from that account. You can ask us to delete your account
        and workspace data by contacting us through the contact page; we
        will keep only what the law or our payment records require us to
        keep.
      </p>

      <h2>Security</h2>
      <p>
        Passwords are hashed, payment secrets and social OAuth secrets are
        kept in environment or secret management (never in ordinary
        settings), and workspace data is isolated so one workspace cannot
        see another&apos;s content.
      </p>

      <p className="mt-8 rounded-[20px] bg-lilac px-5 py-4 text-sm leading-relaxed font-bold text-plum-dark">
        This is a starting draft, not final legal advice. It should be
        reviewed by a lawyer before launch.
      </p>
    </section>
  );
}
