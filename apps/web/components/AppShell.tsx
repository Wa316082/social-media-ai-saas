"use client";

import { useState, type ReactNode } from "react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useAuth } from "@/lib/auth";
import { useWorkspaces } from "@/lib/useWorkspaces";

/**
 * The app shell (Module 7): sidebar + topbar for every /app page.
 *
 * Desktop: fixed sidebar on the left (logo, nav with the active item as
 * a white pill — the same language as the marketing nav), content to
 * the right under a topbar with the workspace picker, the signed-in
 * user's name and Log out.
 *
 * Mobile (360px): the sidebar is hidden; a compact top bar shows the
 * logo and a dark-plum "Menu" pill that opens a slide-down nav.
 */
const NAV = [
  { href: "/app/dashboard", label: "Dashboard" },
  { href: "/app/accounts", label: "Social Accounts" },
  { href: "/app/content", label: "Content" },
  { href: "/app/campaigns", label: "Campaigns" },
  { href: "/app/business", label: "Business" },
  { href: "/app/team", label: "Team" },
  { href: "/app/billing/plans", label: "Billing" },
];

function isActive(pathname: string, href: string): boolean {
  if (href === "/app/billing/plans") return pathname.startsWith("/app/billing");
  if (href === "/app/campaigns") return pathname.startsWith("/app/campaigns");
  return pathname === href;
}

function NavLinks({
  pathname,
  onNavigate,
}: {
  pathname: string;
  onNavigate?: () => void;
}) {
  return (
    <nav aria-label="App" className="flex flex-col gap-1.5">
      {NAV.map((item) => {
        const active = isActive(pathname, item.href);
        return (
          <Link
            key={item.href}
            href={item.href}
            aria-current={active ? "page" : undefined}
            onClick={onNavigate}
            className={`rounded-full px-4 py-2.5 text-sm font-bold transition ${
              active
                ? "bg-plum-dark text-white shadow-sm"
                : "text-plum-mid hover:bg-lilac hover:text-plum-dark"
            }`}
          >
            {item.label}
          </Link>
        );
      })}
    </nav>
  );
}

export default function AppShell({ children }: { children: ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const { user, logout } = useAuth();
  const { workspaces, selectedId, setSelectedId } = useWorkspaces();
  const [menuOpen, setMenuOpen] = useState(false);

  async function onLogout() {
    await logout();
    router.push("/login");
  }

  return (
    <div className="min-h-screen bg-lilac">
      {/* Desktop sidebar */}
      <aside className="fixed inset-y-0 left-0 z-40 hidden w-64 flex-col border-r border-purple/10 bg-white px-5 py-6 lg:flex">
        <Link href="/app/dashboard" className="px-2 text-2xl font-extrabold tracking-tight text-plum-dark">
          Socirova
        </Link>
        <p className="mt-1 px-2 text-xs font-bold tracking-wide text-plum-mid uppercase">
          Customer app
        </p>
        <div className="mt-8">
          <NavLinks pathname={pathname} />
        </div>
        <div className="mt-auto rounded-[20px] bg-lilac px-4 py-4">
          <p className="text-sm font-extrabold text-plum-dark">
            Social accounts are coming soon
          </p>
          <p className="mt-1 text-xs font-medium text-plum-mid">
            Connecting Facebook, Instagram, X and more lands with the OAuth
            module — this is where you will manage them.
          </p>
          <Link
            href="/app/accounts"
            className="mt-3 inline-flex items-center justify-center rounded-full bg-white px-4 py-2 text-xs font-bold text-plum-dark shadow-sm transition hover:bg-lilac-deep"
          >
            See accounts
          </Link>
        </div>
      </aside>

      <div className="lg:pl-64">
        {/* Mobile top bar */}
        <header className="sticky top-0 z-40 border-b border-purple/10 bg-lilac/90 backdrop-blur lg:hidden">
          <div className="flex items-center justify-between gap-3 px-4 py-3">
            <Link href="/app/dashboard" className="text-xl font-extrabold tracking-tight text-plum-dark">
              Socirova
            </Link>
            <button
              type="button"
              aria-expanded={menuOpen}
              aria-controls="app-mobile-nav"
              onClick={() => setMenuOpen((v) => !v)}
              className="inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum"
            >
              {menuOpen ? "Close" : "Menu"}
            </button>
          </div>
          {menuOpen && (
            <div id="app-mobile-nav" className="border-t border-purple/10 bg-white px-4 py-4">
              <NavLinks pathname={pathname} onNavigate={() => setMenuOpen(false)} />
              <div className="mt-4 border-t border-mist pt-4">
                <p className="text-sm font-bold text-plum-dark">
                  {user ? user.name : "Signed in"}
                </p>
                <p className="text-xs font-medium text-plum-mid">{user?.email}</p>
                <button
                  type="button"
                  onClick={() => void onLogout()}
                  className="mt-3 inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum"
                >
                  Log out
                </button>
              </div>
            </div>
          )}
        </header>

        {/* Desktop topbar */}
        <header className="sticky top-0 z-30 hidden items-center justify-between gap-4 border-b border-purple/10 bg-lilac/90 px-6 py-4 backdrop-blur lg:flex xl:px-8">
          <div className="min-w-0">
            {workspaces.length > 0 ? (
              <label className="flex items-center gap-2 text-sm font-bold text-plum-dark">
                <span className="shrink-0">Workspace</span>
                <select
                  value={selectedId}
                  onChange={(e) => setSelectedId(e.target.value)}
                  aria-label="Choose workspace"
                  className="min-w-0 max-w-64 truncate rounded-full border border-purple/30 bg-white px-4 py-2 text-sm font-bold text-plum outline-none focus:border-purple focus:ring-2 focus:ring-lavender"
                >
                  {workspaces.map((w) => (
                    <option key={w.id} value={w.id}>
                      {w.name}
                    </option>
                  ))}
                </select>
              </label>
            ) : (
              <span className="text-sm font-bold text-plum-mid">
                No workspace yet
              </span>
            )}
          </div>
          <div className="flex shrink-0 items-center gap-3">
            <span className="rounded-full bg-white/70 px-4 py-2 text-sm font-bold text-plum-dark">
              {user ? user.name : "…"}
            </span>
            <button
              type="button"
              onClick={() => void onLogout()}
              className="inline-flex min-h-11 items-center justify-center rounded-full bg-white px-5 py-2.5 text-sm font-bold text-plum-dark shadow-sm transition hover:bg-lilac-deep"
            >
              Log out
            </button>
          </div>
        </header>

        <main className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 lg:py-10">
          {children}
        </main>
      </div>
    </div>
  );
}
