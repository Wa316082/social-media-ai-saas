# Socirova Web — Marketing Site + Customer Billing Portal

Next.js (App Router, TypeScript) marketing site and customer billing
portal for Socirova. The billing portal talks to the Laravel API in
`../api` — it does not contain any billing logic of its own. All amounts
come from the API in minor units and are formatted in the UI.

## Marketing site

Public pages: `/` (landing), `/about`, `/features`, `/pricing`,
`/contact`, `/privacy`, `/terms`, plus `/sitemap.xml` and `/robots.txt`.
Shared header/footer live in `components/`; design tokens and layout are
plain CSS in `app/globals.css` (no Tailwind, per the project docs; system
font stack only, no webfonts). The canonical site URL is a placeholder
(`lib/site.ts` — confirm the domain before launch).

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

- All API calls are client-side (`lib/api.ts`: `apiGet` / `apiPost`) from
  browser components. There is no server session in this phase.
- Auth endpoints (`/auth/login`, `/auth/register`) and `/workspaces` use
  the `ApiResponse` envelope `{ success, message, data, errors }`; billing
  endpoints return raw JSON (`{ plans: [...] }`,
  `{ data, trial_available }`, …). `lib/api.ts` unwraps the envelope when
  one is present and otherwise returns the raw body.
- The Sanctum token from `POST /auth/login` is stored in `localStorage`
  under `socirova_token` (with the user under `socirova_user`) — **for
  this dev phase only, NOT a production session design**. A production
  design should use httpOnly cookies / a server session instead.
- A 401 clears the token and redirects to `/login`. API error messages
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
| `/login` | Email + password → `POST /auth/login`, stores token, goes to plans |
| `/register` | Name/email/password → `POST /auth/register` (201, **no token** — sign in after) |
| `/app/billing/plans` | Login-gated plan catalog + workspace picker; purchasable prices link to checkout |
| `/app/billing/checkout` | Login-gated SSLCOMMERZ checkout form; on 201 redirects the browser to `checkout_url` |
| `/app/billing/status` | Login-gated return page; polls subscription + payments until verified, with trial and renew actions |

## Notes / decisions

- No Tailwind — plain CSS in `app/globals.css`, per the project docs.
- No plan prices, statuses, or workspace IDs are hard-coded; everything
  is fetched from the API.
- The checkout return URL carries no workspace id, so the status page
  uses the first owned workspace (with a picker to switch).
- Prices that are not purchasable (non-BDT, or outside the SSLCOMMERZ
  BDT range) are shown disabled with an explanation, not hidden.
- The status page states prominently that a redirect back is not proof
  of payment — only the API's server-side verification counts.
