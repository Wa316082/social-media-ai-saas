"use client";

import { useCallback, useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { ApiError, apiGet, type Workspace } from "./api";
import { clearToken } from "./auth";

/**
 * Shared workspace loading for the billing pages. Fetches GET /workspaces
 * (envelope, unwrapped by apiGet) and selects the first owned workspace
 * by default. The chosen workspace id is what checkout / trial / status
 * need. Returns null workspaces only when the account truly has none.
 */
export function useWorkspaces(token: string | null) {
  const router = useRouter();
  const [workspaces, setWorkspaces] = useState<Workspace[]>([]);
  const [selectedId, setSelectedId] = useState<string>("");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    setError(null);
    try {
      const list = await apiGet<Workspace[]>("/workspaces");
      setWorkspaces(list);
      setSelectedId((prev) =>
        prev && list.some((w) => w.id === prev) ? prev : (list[0]?.id ?? ""),
      );
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        clearToken();
        router.replace("/login");
        return;
      }
      setError(err instanceof Error ? err.message : "Could not load workspaces.");
    } finally {
      setLoading(false);
    }
  }, [token, router]);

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
