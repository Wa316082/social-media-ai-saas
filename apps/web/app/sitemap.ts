import type { Metadata } from "next";
import { SITE_URL } from "@/lib/site";

export default function sitemap() {
  const routes = [
    "",
    "/about",
    "/features",
    "/pricing",
    "/contact",
    "/privacy",
    "/terms",
    "/login",
    "/register",
  ];
  return routes.map((route) => ({
    url: `${SITE_URL}${route || "/"}`,
    lastModified: new Date(),
  }));
}
