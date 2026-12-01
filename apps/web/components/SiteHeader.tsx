"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useAuth } from "@/lib/auth";

const NAV_LINKS = [
  { href: "/features", label: "Features" },
  { href: "/pricing", label: "Pricing" },
  { href: "/about", label: "About" },
  { href: "/contact", label: "Contact" },
];

export default function SiteHeader() {
  const [open, setOpen] = useState(false);
  const pathname = usePathname();
  // The name comes from the server (AuthProvider), never from storage.
  const { user, loading, logout } = useAuth();

  // Close the mobile menu whenever the route changes.
  useEffect(() => {
    setOpen(false);
  }, [pathname]);

  const pill = (active: boolean) =>
    `rounded-full px-4 py-2 text-sm font-bold transition ${
      active
        ? "bg-white text-plum-dark shadow-sm"
        : "bg-white/40 text-plum-dark hover:bg-white/70"
    }`;

  return (
    <header className="sticky top-0 z-50 bg-lilac/90 backdrop-blur-sm">
      <div className="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
        <Link href="/" className="flex items-center gap-2.5" aria-label="Socirova — home">
          <span
            aria-hidden="true"
            className="flex h-9 w-9 items-center justify-center rounded-full bg-plum-dark text-lg font-extrabold text-white"
          >
            S
          </span>
          <span className="text-xl font-extrabold tracking-tight text-plum-dark">
            Socirova
          </span>
        </Link>

        <button
          type="button"
          className="inline-flex min-h-11 items-center gap-2 rounded-full bg-plum-dark px-4 py-2 text-sm font-bold text-white md:hidden"
          aria-expanded={open}
          aria-controls="site-nav"
          aria-label={open ? "Close menu" : "Open menu"}
          onClick={() => setOpen((v) => !v)}
        >
          <span aria-hidden="true" className="text-base leading-none">
            {open ? "✕" : "☰"}
          </span>
          {open ? "Close" : "Menu"}
        </button>

        <nav
          id="site-nav"
          aria-label="Main navigation"
          className={`${
            open ? "flex" : "hidden"
          } absolute inset-x-4 top-full flex-col gap-1 rounded-[24px] bg-paper p-3 shadow-lg md:static md:flex md:flex-row md:items-center md:gap-1.5 md:rounded-none md:bg-transparent md:p-0 md:shadow-none`}
        >
          {NAV_LINKS.map((link) => (
            <Link
              key={link.href}
              href={link.href}
              aria-current={pathname === link.href ? "page" : undefined}
              className={pill(pathname === link.href)}
            >
              {link.label}
            </Link>
          ))}
          <Link href="/app/billing/plans" className={pill(pathname.startsWith("/app/billing"))}>
            Billing
          </Link>
          <span className="hidden h-6 w-px bg-plum/15 md:block" aria-hidden="true" />
          {user ? (
            <>
              <span className="rounded-full bg-white/40 px-4 py-2 text-sm font-bold text-plum-dark">
                Hi, {user.name}
              </span>
              <button
                type="button"
                className="rounded-full bg-white/40 px-4 py-2 text-sm font-bold text-plum-dark transition hover:bg-white/70"
                onClick={() => void logout()}
              >
                Log out
              </button>
            </>
          ) : (
            !loading && (
              <>
                <Link
                  href="/login"
                  className="rounded-full bg-white/40 px-4 py-2 text-sm font-bold text-plum-dark transition hover:bg-white/70"
                >
                  Log in
                </Link>
                <Link
                  href="/register"
                  className="rounded-full bg-plum-dark px-4 py-2 text-sm font-bold text-white transition hover:bg-plum"
                >
                  Get started
                </Link>
              </>
            )
          )}
        </nav>
      </div>
    </header>
  );
}
