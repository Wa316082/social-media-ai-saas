"use client";

import { usePathname } from "next/navigation";
import type { ReactNode } from "react";
import SiteHeader from "@/components/SiteHeader";
import SiteFooter from "@/components/SiteFooter";

/**
 * Page chrome: the marketing header + footer wrap every public page,
 * but /app/* renders inside the app shell instead (app/app/layout.tsx).
 * Without this, the dashboard would sit under the marketing nav.
 */
export default function AppChrome({ children }: { children: ReactNode }) {
  const pathname = usePathname();
  if (pathname?.startsWith("/app")) {
    return <main>{children}</main>;
  }
  return (
    <>
      <SiteHeader />
      <main>{children}</main>
      <SiteFooter />
    </>
  );
}
