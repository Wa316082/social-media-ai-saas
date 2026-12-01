import type { Metadata } from "next";
import "./globals.css";
import SiteHeader from "@/components/SiteHeader";
import SiteFooter from "@/components/SiteFooter";
import { SITE_URL } from "@/lib/site";

export const metadata: Metadata = {
  metadataBase: new URL(SITE_URL),
  title: {
    default: "Socirova — Create. Schedule. Grow.",
    template: "%s | Socirova",
  },
  description:
    "Socirova is an AI-powered social media management platform for creators, small businesses, brands, teams, and agencies. Create, schedule, and grow — all in one place.",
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

export default function RootLayout({
  children,
}: Readonly<{ children: React.ReactNode }>) {
  return (
    <html lang="en">
      <body>
        <SiteHeader />
        <main className="container">{children}</main>
        <SiteFooter />
      </body>
    </html>
  );
}
