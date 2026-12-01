import { WorkspaceProvider } from "@/lib/useWorkspaces";
import AppShell from "@/components/AppShell";

/**
 * App layout (Module 7): every /app page renders inside the app shell
 * (sidebar + topbar) with one shared WorkspaceProvider, instead of the
 * marketing header/footer (see components/AppChrome.tsx).
 */
export default function AppLayout({ children }: { children: React.ReactNode }) {
  return (
    <WorkspaceProvider>
      <AppShell>{children}</AppShell>
    </WorkspaceProvider>
  );
}
