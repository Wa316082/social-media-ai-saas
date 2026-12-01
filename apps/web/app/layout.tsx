import type { Metadata } from "next";
import Link from "next/link";
import "./globals.css";
import { LogoutButton } from "@/lib/auth";

export const metadata: Metadata = {
  title: "Socirova — Billing",
  description: "Socirova customer billing portal",
};

export default function RootLayout({
  children,
}: Readonly<{ children: React.ReactNode }>) {
  return (
    <html lang="en">
      <body>
        <header className="site-header">
          <Link href="/" className="brand">
            Socirova
          </Link>
          <nav>
            <Link href="/app/billing/plans">Plans</Link>
            <Link href="/login">Log in</Link>
            <LogoutButton />
          </nav>
        </header>
        <main className="container">{children}</main>
        <footer className="site-footer">
          Customer billing portal — payments are verified server-side by the
          API before any subscription is granted.
        </footer>
      </body>
    </html>
  );
}
