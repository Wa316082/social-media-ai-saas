"use client";

import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useState,
  type ReactNode,
} from "react";
import { ApiError, apiGet, apiPost, type Workspace } from "./api";
import { useAuth } from "./auth";
import { useToast } from "./toast";

/**
 * Shared workspace state (Module 7). One provider, mounted in the app
 * shell (app/app/layout.tsx), owns loading + selection for every /app
 * page — the topbar picker and all pages read the same selected
 * workspace, instead of each page fetching /workspaces on its own.
 *
 * The selection lives only in memory (React context) for the session:
 * Module 6 removed localStorage on purpose, so nothing is persisted to
 * browser storage here either.
 *
 * A 401 here is handled centrally (session-expired toast + redirect to
 * /login, see lib/auth.tsx) and is not surfaced as a workspace error.
 */
interface WorkspaceContextValue {
  workspaces: Workspace[];
  selectedId: string;
  setSelectedId: (id: string) => void;
  selected: Workspace | null;
  loading: boolean;
  error: string | null;
  /** Re-fetch GET /workspaces. */
  refresh: () => Promise<void>;
  /**
   * Create a workspace via POST /workspaces, add it to the list and
   * select it. Throws ApiError on validation failure so the calling
   * form can show field errors inline.
   */
  createWorkspace: (input: {
    name: string;
    timezone?: string;
  }) => Promise<Workspace>;
}

const WorkspaceContext = createContext<WorkspaceContextValue | null>(null);

export function WorkspaceProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  const { toast } = useToast();
  const [workspaces, setWorkspaces] = useState<Workspace[]>([]);
  const [selectedId, setSelectedId] = useState<string>("");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!user) return;
    setLoading(true);
    setError(null);
    try {
      const list = await apiGet<Workspace[]>("/workspaces");
      setWorkspaces(list);
      setSelectedId((prev) =>
        prev && list.some((w) => w.id === prev) ? prev : (list[0]?.id ?? ""),
      );
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      const message =
        err instanceof Error ? err.message : "Could not load workspaces.";
      setError(message);
      toast("error", message);
    } finally {
      setLoading(false);
    }
  }, [user, toast]);

  useEffect(() => {
    if (!user) {
      setWorkspaces([]);
      setSelectedId("");
      setLoading(false);
      return;
    }
    void load();
  }, [user, load]);

  const createWorkspace = useCallback(
    async (input: { name: string; timezone?: string }) => {
      const created = await apiPost<Workspace>("/workspaces", {
        name: input.name,
        timezone: input.timezone || undefined,
      });
      setWorkspaces((prev) => [created, ...prev]);
      setSelectedId(created.id);
      toast("success", `Workspace “${created.name}” created.`);
      return created;
    },
    [toast],
  );

  const selected = workspaces.find((w) => w.id === selectedId) ?? null;

  return (
    <WorkspaceContext.Provider
      value={{
        workspaces,
        selectedId,
        setSelectedId,
        selected,
        loading,
        error,
        refresh: load,
        createWorkspace,
      }}
    >
      {children}
    </WorkspaceContext.Provider>
  );
}

/** The hook every /app page already uses — same shape as before. */
export function useWorkspaces(): WorkspaceContextValue {
  const ctx = useContext(WorkspaceContext);
  if (!ctx) throw new Error("useWorkspaces must be used inside WorkspaceProvider");
  return ctx;
}

/** Workspace picker shared by the billing pages. */
export function WorkspacePicker({
  workspaces,
  selectedId,
  onChange,
  disabled,
}: {
  workspaces: Workspace[];
  selectedId: string;
  onChange: (id: string) => void;
  disabled?: boolean;
}) {
  if (workspaces.length === 0) return null;
  return (
    <label className="block text-sm font-bold text-plum-dark">
      <span>Workspace</span>
      <select
        value={selectedId}
        disabled={disabled}
        onChange={(e) => onChange(e.target.value)}
        className="mt-1.5 w-full rounded-2xl border border-purple/30 bg-white px-4 py-3 text-sm font-medium text-plum outline-none focus:border-purple focus:ring-2 focus:ring-lavender"
      >
        {workspaces.map((w) => (
          <option key={w.id} value={w.id}>
            {w.name} ({w.slug})
          </option>
        ))}
      </select>
    </label>
  );
}
