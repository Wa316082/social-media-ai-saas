"use client";

import { useCallback, useEffect, useState } from "react";
import { ApiError, apiGet, type Workspace } from "./api";
import { useAuth } from "./auth";
import { useToast } from "./toast";

/**
 * Shared workspace loading for the billing pages. Fetches GET /workspaces
 * (envelope, unwrapped by apiGet) once the signed-in user is known, and
 * selects the first owned workspace by default. The chosen workspace id
 * is what checkout / trial / status need. Returns null workspaces only
 * when the account truly has none.
 *
 * A 401 here is handled centrally (session-expired toast + redirect to
 * /login, see lib/auth.tsx) and is not surfaced as a workspace error.
 */
export function useWorkspaces() {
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
    void load();
  }, [load]);

  const selected = workspaces.find((w) => w.id === selectedId) ?? null;

  return { workspaces, selectedId, setSelectedId, selected, loading, error };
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
