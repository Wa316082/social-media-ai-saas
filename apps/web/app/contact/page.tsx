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
    <section className="bg-lilac pt-12 pb-16">
      <div className="mx-auto max-w-2xl px-4 sm:px-6">
        <h1 className="text-4xl leading-[1.08] font-extrabold tracking-tight text-plum-dark sm:text-5xl">
          Contact us
        </h1>
        <p className="mt-4 text-lg leading-relaxed font-medium text-plum-mid">
          Questions about plans, trials, billing, or what Socirova can do for
          you? Send a message — we will get back to you.
        </p>
        <div className="mt-8 rounded-[24px] bg-white p-7 shadow-sm">
          <ContactForm />
        </div>
        <p className="mt-5 text-sm font-medium text-plum-mid">
          If you already have an account, you can also check your subscription
          and payment status in the{" "}
          <a href="/app/billing/plans" className="font-bold text-purple underline">
            billing portal
          </a>
          .
        </p>
      </div>
    </section>
  );
}
