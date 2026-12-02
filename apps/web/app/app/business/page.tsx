"use client";

import { useCallback, useEffect, useState } from "react";
import {
  ApiError,
  apiGet,
  apiPut,
  type BusinessProfile,
  type BusinessProfileInput,
} from "@/lib/api";
import { useRequireLogin } from "@/lib/auth";
import { useToast } from "@/lib/toast";
import { useWorkspaces } from "@/lib/useWorkspaces";
import CreateWorkspaceForm from "@/components/CreateWorkspaceForm";

/**
 * Business profile (Module 11 slice 1) — the brand voice for one
 * workspace: name, what the business does, tone, target audience.
 * Filled in once here, the API prepends it to every AI generation
 * prompt for the workspace, so the content page's AI panel only ever
 * needs the subject of the post. All four fields are optional.
 *
 * Loads via GET /workspaces/{id}/business-profile (null fields when
 * no profile exists yet) and saves via PUT to the same path.
 */

/**
 * Human message for an API failure. Laravel validation 422s carry the
 * real message inside `errors`, while top-level `message` is just
 * "The given data was invalid." — so prefer the first field error,
 * without its field prefix. (Same helper as the content page.)
 */
function apiErrorMessage(err: unknown, fallback: string): string {
  if (err instanceof ApiError) {
    const lines = err.fieldErrorLines();
    if (lines.length > 0) {
      const first = lines[0];
      const colon = first.indexOf(": ");
      return colon >= 0 ? first.slice(colon + 2) : first;
    }
    return err.message;
  }
  return err instanceof Error ? err.message : fallback;
}

const inputClass =
  "mt-1.5 w-full rounded-2xl border border-purple/30 bg-white px-4 py-3 text-sm font-medium text-plum outline-none focus:border-purple focus:ring-2 focus:ring-lavender";
const btnDark =
  "inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-5 py-2.5 text-sm font-bold text-white transition hover:bg-plum disabled:opacity-50";

const MAX_NAME = 255;
const MAX_DESCRIPTION = 2000;
const MAX_TONE = 100;
const MAX_AUDIENCE = 1000;

type FieldErrors = Partial<
  Record<keyof BusinessProfileInput, string[]>
>;

export default function BusinessPage() {
  const user = useRequireLogin();
  const { toast } = useToast();
  const {
    workspaces,
    selectedId,
    selected,
    loading: wsLoading,
  } = useWorkspaces();

  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [businessName, setBusinessName] = useState("");
  const [description, setDescription] = useState("");
  const [tone, setTone] = useState("");
  const [targetAudience, setTargetAudience] = useState("");
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [saving, setSaving] = useState(false);
  const [savedAt, setSavedAt] = useState<string | null>(null);

  const loadProfile = useCallback(async () => {
    if (!user || !selectedId) {
      setLoading(false);
      return;
    }
    setLoading(true);
    setLoadError(null);
    setFieldErrors({});
    try {
      const res = await apiGet<BusinessProfile>(
        `/workspaces/${selectedId}/business-profile`,
      );
      setBusinessName(res.business_name ?? "");
      setDescription(res.description ?? "");
      setTone(res.tone ?? "");
      setTargetAudience(res.target_audience ?? "");
      setSavedAt(res.updated_at);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      const message = apiErrorMessage(err, "Could not load your business profile.");
      setLoadError(message);
      toast("error", message);
    } finally {
      setLoading(false);
    }
  }, [user, selectedId, toast]);

  useEffect(() => {
    void loadProfile();
  }, [loadProfile]);

  async function saveProfile() {
    if (!selectedId || saving) return;
    setSaving(true);
    setFieldErrors({});
    try {
      const body: BusinessProfileInput = {
        business_name: businessName.trim() || null,
        description: description.trim() || null,
        tone: tone.trim() || null,
        target_audience: targetAudience.trim() || null,
      };
      const res = await apiPut<BusinessProfile>(
        `/workspaces/${selectedId}/business-profile`,
        body,
      );
      setSavedAt(res.updated_at);
      toast("success", "Business profile saved — the AI will write in this voice from now on.");
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return;
      if (err instanceof ApiError && err.status === 422 && err.errors) {
        setFieldErrors(err.errors as FieldErrors);
        toast("error", apiErrorMessage(err, "Check the highlighted fields."));
      } else {
        toast("error", apiErrorMessage(err, "Could not save the business profile."));
      }
    } finally {
      setSaving(false);
    }
  }

  if (!user) {
    return (
      <div className="py-8 text-center">
        <p className="text-sm font-bold text-plum-mid">Checking your login…</p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-4xl font-extrabold tracking-tight text-plum-dark">
          Business profile
        </h1>
        <p className="mt-2 max-w-2xl text-sm font-bold text-plum-mid">
          Tell Socirova about your business once — the AI writes every
          caption in this voice, so on the content page you only type the
          subject
          {selected ? ` for ${selected.name}` : ""}.
        </p>
      </header>

      {!wsLoading && workspaces.length === 0 && <CreateWorkspaceForm />}

      {loadError && (
        <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7" role="alert">
          <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
            {loadError}
          </p>
          <button type="button" onClick={() => void loadProfile()} className={`${btnDark} mt-4`}>
            Try again
          </button>
        </section>
      )}

      {loading ? (
        <div className="animate-pulse rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
          <div className="h-5 w-48 rounded-full bg-mist" />
          <div className="mt-3 h-12 w-full rounded-2xl bg-mist" />
          <div className="mt-3 h-24 w-full rounded-2xl bg-mist" />
        </div>
      ) : (
        <section className="rounded-[24px] bg-white p-6 shadow-sm sm:p-7">
          <h2 className="text-xl font-extrabold text-plum-dark">Your business</h2>
          <p className="mt-1 text-sm font-medium text-plum-mid">
            Everything here is optional — fill in what you have, and leave
            the rest blank. The AI only uses the fields you fill in.
          </p>

          <label className="mt-5 block text-sm font-bold text-plum-dark">
            <span>Business name</span>
            <input
              type="text"
              value={businessName}
              onChange={(e) => setBusinessName(e.target.value.slice(0, MAX_NAME))}
              maxLength={MAX_NAME}
              placeholder="e.g. Sunny Café"
              className={inputClass}
            />
          </label>
          {fieldErrors.business_name && (
            <p className="mt-1 text-sm font-bold text-red-700" role="alert">
              {fieldErrors.business_name[0]}
            </p>
          )}
          <p className="mt-1 text-right text-xs font-bold text-plum-mid">
            {businessName.length} / {MAX_NAME}
          </p>

          <label className="mt-4 block text-sm font-bold text-plum-dark">
            <span>What does the business do?</span>
            <textarea
              value={description}
              onChange={(e) => setDescription(e.target.value.slice(0, MAX_DESCRIPTION))}
              rows={4}
              maxLength={MAX_DESCRIPTION}
              placeholder="e.g. A neighbourhood café serving handmade pastries and single-origin coffee."
              className={inputClass}
            />
          </label>
          {fieldErrors.description && (
            <p className="mt-1 text-sm font-bold text-red-700" role="alert">
              {fieldErrors.description[0]}
            </p>
          )}
          <p className="mt-1 text-right text-xs font-bold text-plum-mid">
            {description.length} / {MAX_DESCRIPTION}
          </p>

          <label className="mt-4 block text-sm font-bold text-plum-dark">
            <span>Tone</span>
            <input
              type="text"
              value={tone}
              onChange={(e) => setTone(e.target.value.slice(0, MAX_TONE))}
              maxLength={MAX_TONE}
              placeholder="e.g. warm and friendly"
              className={inputClass}
            />
          </label>
          {fieldErrors.tone && (
            <p className="mt-1 text-sm font-bold text-red-700" role="alert">
              {fieldErrors.tone[0]}
            </p>
          )}
          <p className="mt-1 text-right text-xs font-bold text-plum-mid">
            {tone.length} / {MAX_TONE}
          </p>

          <label className="mt-4 block text-sm font-bold text-plum-dark">
            <span>Target audience</span>
            <textarea
              value={targetAudience}
              onChange={(e) => setTargetAudience(e.target.value.slice(0, MAX_AUDIENCE))}
              rows={3}
              maxLength={MAX_AUDIENCE}
              placeholder="e.g. Local families and remote workers in the neighbourhood."
              className={inputClass}
            />
          </label>
          {fieldErrors.target_audience && (
            <p className="mt-1 text-sm font-bold text-red-700" role="alert">
              {fieldErrors.target_audience[0]}
            </p>
          )}
          <p className="mt-1 text-right text-xs font-bold text-plum-mid">
            {targetAudience.length} / {MAX_AUDIENCE}
          </p>

          <div className="mt-5 flex flex-wrap items-center gap-3">
            <button
              type="button"
              disabled={saving || !selectedId}
              onClick={() => void saveProfile()}
              className={btnDark}
            >
              {saving ? "Saving…" : "Save business profile"}
            </button>
            {savedAt && (
              <span className="text-xs font-bold text-plum-mid">
                Last saved{" "}
                {new Date(savedAt).toLocaleString("en-GB", {
                  day: "numeric",
                  month: "short",
                  year: "numeric",
                  hour: "2-digit",
                  minute: "2-digit",
                })}
              </span>
            )}
          </div>
        </section>
      )}
    </div>
  );
}
