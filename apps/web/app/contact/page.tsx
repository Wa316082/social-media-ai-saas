import type { Metadata } from "next";
import ContactForm from "@/components/ContactForm";
import { SITE_URL } from "@/lib/site";

export const metadata: Metadata = {
  title: "Contact",
  description:
    "Contact Socirova — ask about plans, trials, billing, or features. Send a message and we will get back to you.",
  alternates: { canonical: `${SITE_URL}/contact` },
  openGraph: {
    title: "Contact | Socirova",
    description:
      "Contact Socirova — ask about plans, trials, billing, or features.",
    type: "website",
    siteName: "Socirova",
    url: `${SITE_URL}/contact`,
  },
  twitter: {
    card: "summary",
    title: "Contact | Socirova",
    description:
      "Contact Socirova — ask about plans, trials, billing, or features.",
  },
  robots: { index: true, follow: true },
};

export default function ContactPage() {
  return (
    <section className="narrow" style={{ paddingTop: "3rem" }}>
      <h1>Contact us</h1>
      <p className="hero-sub">
        Questions about plans, trials, billing, or what Socirova can do for
        you? Send a message — we will get back to you.
      </p>
      <ContactForm />
      <p className="muted">
        If you already have an account, you can also check your subscription
        and payment status in the{" "}
        <a href="/app/billing/plans">billing portal</a>.
      </p>
    </section>
  );
}
