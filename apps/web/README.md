# Socirova Web — Marketing Site + Customer Billing Portal

Next.js (App Router, TypeScript) marketing site and customer billing
portal for Socirova. The billing portal talks to the Laravel API in
`../api` — it does not contain any billing logic of its own. All amounts
come from the API in minor units and are formatted in the UI.

## Marketing site

Public pages: `/` (landing), `/about`, `/features`, `/pricing`,
`/contact`, `/privacy`, `/terms`, plus `/sitemap.xml` and `/robots.txt`.
Shared header/footer live in `components/`; the design system is Tailwind
CSS v4 (`app/globals.css` holds the `@theme` palette and a few custom
utilities: the hero watermark, the sunburst rays, and the dome arch).
The font is Manrope via `next/font/google` (`app/layout.tsx`), falling
back to the system stack if the font fetch ever fails. The canonical site
URL is a placeholder (`lib/site.ts` — confirm the domain before launch).

The design follows the Dribbble “AI Agent Website Design” reference:
a light pastel-purple world, dark-plum pill buttons, pastel feature
strips, and a white dome arch over the feature stack. The hero robot is
a hand-drawn inline SVG (`components/HeroRobot.tsx`) — no binary image
is committed, so the GitHub snapshot push stays text-only.

> **Pricing placeholder — confirm before launch.** The $19 / $49 / $99
> monthly prices on the marketing pages come only from `lib/pricing.ts`
> and are the blueprint proposals, not confirmed prices. The billing
> portal never reads that file; it always fetches live prices from the
> API. AI content generation and social publishing are marked
> “coming soon” wherever the site mentions them — they are not live yet.
> The contact form has no email delivery connected yet, and the privacy
> and terms pages are starting drafts, not final legal advice.

## Run

```bash
npm install
npm run dev    # http://localhost:3000
```

Production build check:

```bash
npm run build
npm start      # http://localhost:3000
```

## Environment

Copy `.env.example` to `.env.local` (a `.env.local` with localhost
defaults is already included so `npm run dev` works out of the box):

| Variable | Default | Meaning |
| --- | --- | --- |
| `NEXT_PUBLIC_API_URL` | `http://127.0.0.1:8000/api/v1` | Base URL of the Laravel API |
| `NEXT_PUBLIC_WEB_URL` | `http://localhost:3000` | Public URL of this app (checkout return target) |

## How it talks to the API

- All API calls are same-origin (`lib/api.ts`: `apiGet` / `apiPost` call
  `/api/v1/...` on this app). A Next.js Route Handler
  (`app/api/[...path]/route.ts`) reads the Sanctum token from the
  httpOnly `socirova_session` cookie and forwards the request to Laravel
  with `Authorization: Bearer <token>`. The browser never sees the
  token — there is no token in localStorage, sessionStorage, or any
  JS-readable store, and no client code sends an Authorization header.
- Auth endpoints (`/auth/login`, `/auth/register`) and `/workspaces` use
  the `ApiResponse` envelope `{ success, message, data, errors }`; billing
  endpoints return raw JSON (`{ plans: [...] }`,
  `{ data, trial_available }`, …). `lib/api.ts` unwraps the envelope when
  one is present and otherwise returns the raw body.
- Session (Module 6): signing in goes through `POST /api/auth/login`
  (Route Handler), which forwards the credentials to Laravel server-side
  and stores the token in the `socirova_session` cookie — HttpOnly,
  SameSite=Lax, Path=/, Secure only in production, Max-Age 7 days (the
  choice is documented in `lib/api-server.ts`). The handler returns only
  the user object, never the token. `POST /api/auth/logout` revokes the
  token in Laravel (`POST /api/v1/auth/logout`) and clears the cookie —
  even when the Laravel call fails, the cookie is still cleared.
  `AuthProvider` (`lib/auth.tsx`) loads the current user from the server
  (`GET /api/v1/user`) and exposes `{ user, loading, refresh, logout }`.
- Route protection: `middleware.ts` redirects `/app/*` without a cookie
  to `/login?next=…`, and `/login` / `/register` with a cookie to
  `/app/billing/plans`. Middleware can only check the cookie EXISTS, not
  that the token is valid — real validity is enforced by Laravel on every
  API call. A 401 from any API call clears the session, shows a
  “session expired” toast, and sends the user to `/login`.
- Notifications: `ToastProvider` (`lib/toast.tsx`, mounted in the root
  layout) + `useToast()` — dark-plum pills, bottom-right, auto-dismiss
  after 5s. Wired into login / register / logout, trial start, checkout
  failure, payment confirmation / failure on the status page, and session
  expiry. Field-level validation stays inline on the forms; toasts are
  for the outcome.
- A 401 clears the session and redirects to `/login`. API error messages
  are shown to the user; stack traces are never shown.

## Pages

| Route | What it does |
| --- | --- |
| `/` | Marketing landing page (hero, features, how it works, pricing preview, FAQ) |
| `/about` | What Socirova is, who it is for, mission, roadmap |
| `/features` | One section per capability; AI / social publishing marked “coming soon” |
| `/pricing` | Tier comparison; prices from `lib/pricing.ts` only (placeholders — confirm before launch) |
| `/contact` | Contact form (validation + success state; email delivery not connected yet) |
| `/privacy`, `/terms` | Starting drafts, not final legal advice |
| `/login` | Email + password → `POST /api/auth/login` (Route Handler, sets the httpOnly session cookie), goes to plans |
| `/register` | Name/email/password → `POST /api/auth/register` (201, **no token** — sign in after) |
| `/app/billing/plans` | Login-gated plan catalog + workspace picker; purchasable prices link to checkout |
| `/app/billing/checkout` | Login-gated SSLCOMMERZ checkout form; on 201 redirects the browser to `checkout_url` |
| `/app/billing/status` | Login-gated return page; polls subscription + payments until verified, with trial and renew actions |

## Notes / decisions

- Tailwind CSS v4 in `app/globals.css` (`@theme` palette + a few custom
  utilities: hero watermark, sunburst, dome arch, toast animation).
- No plan prices, statuses, or workspace IDs are hard-coded; everything
  is fetched from the API.
- The checkout return URL carries no workspace id, so the status page
  uses the first owned workspace (with a picker to switch).
- Prices that are not purchasable (non-BDT, or outside the SSLCOMMERZ
  BDT range) are shown disabled with an explanation, not hidden.
- The status page states prominently that a redirect back is not proof
  of payment — only the API's server-side verification counts.
