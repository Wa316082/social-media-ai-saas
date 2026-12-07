"use client";

import { useCallback, useEffect, useState } from "react";
import { apiGet, apiPost, apiPatch, apiDelete, ApiError } from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import { useWorkspaces } from "@/lib/useWorkspaces";

type Member = {
  id: number;
  name: string;
  email: string;
  role: string;
  status: string;
  joined_at: string | null;
};
type Pending = { workspace_id: string; workspace_name: string; role: string };

const roles = ["admin", "manager", "editor", "viewer"] as const;

export default function TeamPage() {
  const user = useRequireLogin();
  const { selectedId, refresh } = useWorkspaces();
  const [members, setMembers] = useState<Member[]>([]);
  const [pending, setPending] = useState<Pending[]>([]);
  const [email, setEmail] = useState("");
  const [role, setRole] = useState<(typeof roles)[number]>("editor");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");

  const load = useCallback(async () => {
    if (!user) return;
    try {
      const invites = await apiGet<Pending[]>("/team/invitations");
      setPending(invites ?? []);
      if (selectedId) {
        setMembers(await apiGet<Member[]>(`/workspaces/${selectedId}/team`));
      } else {
        setMembers([]);
      }
    } catch (error) {
      setMessage(error instanceof ApiError ? error.message : "Unable to load team.");
    }
  }, [user, selectedId]);

  useEffect(() => { void load(); }, [load]);

  async function perform(operation: () => Promise<unknown>, text: string) {
    setBusy(true); setMessage("");
    try {
      await operation();
      await refresh();
      await load();
      setMessage(text);
    } catch (error) {
      setMessage(error instanceof ApiError ? error.fieldErrorLines().join(" ") || error.message
        : "The request failed.");
    } finally { setBusy(false); }
  }

  if (!user) return <p>Checking login…</p>;

  return (
    <main className="space-y-6">
      <header>
        <h1 className="text-3xl font-extrabold text-plum-dark">Workspace team</h1>
        <p className="mt-2 text-sm text-plum-mid">
          Invite registered users, control their roles and accept your workspace invitations.
        </p>
      </header>

      {message && <p role="status" className="rounded-xl bg-white p-3 text-sm text-plum-dark">{message}</p>}

      {pending.length > 0 && (
        <section className="rounded-2xl bg-white p-5 shadow-sm">
          <h2 className="text-xl font-bold">Your pending invitations</h2>
          <div className="mt-3 space-y-3">
            {pending.map((invite) => (
              <div key={invite.workspace_id} className="flex items-center justify-between gap-3 border-b py-2">
                <span>{invite.workspace_name} ({invite.role})</span>
                <button disabled={busy} className="rounded-full bg-plum-dark px-4 py-2 text-white"
                  onClick={() => perform(
                    () => apiPost(`/workspaces/${invite.workspace_id}/team/accept`, {}),
                    "Workspace invitation accepted."
                  )}>
                  Accept
                </button>
              </div>
            ))}
          </div>
        </section>
      )}

      {selectedId && (
        <>
          <section className="rounded-2xl bg-white p-5 shadow-sm">
            <h2 className="text-xl font-bold">Invite a member</h2>
            <p className="mt-1 text-xs text-plum-mid">
              The person must first create and verify a Socirova account.
              Team seats include the workspace owner and depend on the plan.
            </p>
            <form className="mt-4 flex flex-wrap items-end gap-3" onSubmit={(e) => {
              e.preventDefault();
              void perform(
                () => apiPost(`/workspaces/${selectedId}/team/invitations`, { email, role }),
                "Invitation created. The user can accept it from their Team page."
              );
            }}>
              <label className="flex-1 text-sm font-semibold">
                Email
                <input required type="email" value={email} onChange={(e) => setEmail(e.target.value)}
                  className="mt-1 block w-full rounded-xl border p-3" placeholder="colleague@example.com" />
              </label>
              <label className="text-sm font-semibold">
                Role
                <select className="mt-1 block rounded-xl border p-3" value={role}
                  onChange={(e) => setRole(e.target.value as typeof role)}>
                  {roles.map((r) => <option key={r} value={r}>{r}</option>)}
                </select>
              </label>
              <button disabled={busy} type="submit" className="rounded-full bg-plum-dark px-5 py-3 text-white">
                {busy ? "Saving…" : "Invite"}
              </button>
            </form>
          </section>

          <section className="rounded-2xl bg-white p-5 shadow-sm">
            <h2 className="text-xl font-bold">Members</h2>
            <ul className="mt-4 space-y-3">
              {members.map((m) => (
                <li key={m.id} className="flex flex-wrap items-center justify-between gap-3 border-b pb-3">
                  <div>
                    <div className="font-bold text-plum-dark">{m.name}</div>
                    <div className="text-xs text-plum-mid">{m.email} · {m.role} · {m.status}</div>
                  </div>
                  {m.role !== "owner" && (
                    <div className="flex items-center gap-2">
                      <select aria-label={`Role for ${m.email}`} disabled={busy} value={m.role}
                        className="rounded-xl border px-2 py-2"
                        onChange={(e) => void perform(
                          () => apiPatch(`/workspaces/${selectedId}/team/${m.id}`, { role: e.target.value }),
                          "Role updated."
                        )}>
                        {roles.map((r) => <option key={r} value={r}>{r}</option>)}
                      </select>
                      <button disabled={busy} className="rounded-xl border px-3 py-2 text-sm"
                        onClick={() => void perform(
                          () => apiPatch(`/workspaces/${selectedId}/team/${m.id}`, {
                            status: m.status === "suspended" ? "active" : "suspended",
                          }),
                          "Membership updated."
                        )}>
                        {m.status === "suspended" ? "Reactivate" : "Suspend"}
                      </button>
                      <button disabled={busy} className="rounded-xl border px-3 py-2 text-sm text-red-700"
                        onClick={() => {
                          if (window.confirm(`Remove ${m.email} from this workspace?`)) {
                            void perform(
                              () => apiDelete(`/workspaces/${selectedId}/team/${m.id}`),
                              "Member removed."
                            );
                          }
                        }}>Remove</button>
                    </div>
                  )}
                </li>
              ))}
            </ul>
          </section>
        </>
      )}
    </main>
  );
}
