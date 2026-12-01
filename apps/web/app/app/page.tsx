import { redirect } from "next/navigation";

/** /app has no content of its own — the dashboard is the landing page. */
export default function AppIndex() {
  redirect("/app/dashboard");
}
