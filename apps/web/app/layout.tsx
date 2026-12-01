import type { Metadata } from "next";
import { Manrope } from "next/font/google";
import "./globals.css";
import SiteHeader from "@/components/SiteHeader";
import SiteFooter from "@/components/SiteFooter";
import { AuthProvider } from "@/lib/auth";
import { ToastProvider } from "@/lib/toast";
import { SITE_URL } from "@/lib/site";

// Manrope: the single geometric sans for the whole site, matching the
// reference design's Poppins/Manrope look. next/font downloads it at build
// time; if the font fetch ever breaks the build, drop this import and the
// system stack in globals.css takes over.
const manrope = Manrope({
  subsets: ["latin"],
  weight: ["400", "500", "600", "700", "800"],
  variable: "--font-manrope",
  display: "swap",
});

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
    <html lang="en" className={manrope.variable}>
      <body>
        <ToastProvider>
          <AuthProvider>
            <SiteHeader />
            <main>{children}</main>
            <SiteFooter />
          </AuthProvider>
        </ToastProvider>
      </body>
    </html>
  );
}
