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

## Testing the full subscribe flow (dev only, Module 8)

While the project is still being built, payments can be tested end to
end without SSLCOMMERZ credentials and without real money. The Laravel
API runs the test payment through the **same** server-side fulfillment
chain as a verified gateway payment — only the gateway session and the
money are fake.

1. In `../api/.env` (local only) set `PAYMENTS_TEST_MODE=true` and run
   the API with `php artisan serve` (or your Laragon vhost). The flag is
   ignored unless `APP_ENV` is `local` or `testing`, so it can never
   enable test payments in production.
2. Staff loop (admin panel, Filament at `/admin`): Plans → create a plan
   (name/code auto-generated from the name) → open it → **Add Price**
   (currency **BDT**, monthly, e.g. `49.00`, Activate New Price) →
   **Manage Features** (enable `social_accounts.max` and
   `scheduled_posts.monthly` with limits) → **Publish**. Publish refuses
   a plan with no active price or without those two entitlements.
3. Customer loop (this app): register → log in → create a workspace
   (dashboard or billing page) → Billing → Plans → pick the plan →
   **Checkout** → fill in payer contact → the page shows a
   **TEST MODE — no real money will be charged** card instead of a
   gateway redirect → **Pay (test)** → the status page polls the real
   subscription + payments APIs and shows the subscription **active**
   with the payment's fulfilment `applied` and a **TEST** badge.
4. Staff check: Filament → Payment Fulfillments / Payment Receipts show
   the payment with a **TEST** badge. The receipt is a real receipt row
   for a test payment — no money moved.

Notes:

- The browser never decides test mode: the checkout response carries
  `test_mode` / `test_pay_url` only when the server allows it. With the
  flag off, checkout redirects to the SSLCOMMERZ page exactly as before.
- Renewals: the **Renew** buttons on the plans/status pages link to the
  initial checkout page (`/app/billing/checkout?plan_price_id=…`), not
  to the renewal-checkout API — there is no renewal UI yet. While a
  subscription is active that checkout refuses with “already has an
  active paid subscription”; after the term expires the same checkout
  page re-purchases the plan, and the test-pay card covers that too. The
  renewal-checkout API (`POST /workspaces/{id}/billing/renewals/checkout`
  + test-pay) is test-mode-aware and covered by API tests, but has no
  button in the UI.
- Test payments are dev-only and can never run in production: the API
  answers 404 for the test-pay endpoint when the flag is off or the
  environment is not `local`/`testing`, and a payment the real gateway
  already verified can never be re-marked by test-pay.

## Connecting social accounts

Social accounts connect through each network's official OAuth flow
(Module 9, docs Phase 7.1). The accounts page
(`/app/accounts`) lists all seven providers and their live state from
`GET /workspaces/{id}/social-accounts`; a provider shows **Not
configured yet** until its app credentials are set in `../api/.env`
— nothing is faked, and a **Connect** button only works once the
provider is configured and the workspace's plan allows another
connected account.

| Provider | Env vars (Laravel `.env`) | What to create | Redirect URI | Scopes |
| --- | --- | --- | --- | --- |
| Facebook | `FACEBOOK_CLIENT_ID`, `FACEBOOK_CLIENT_SECRET` | Meta developer app | `{API_URL}/api/v1/social-accounts/callback/facebook` | `pages_show_list`, `pages_read_engagement`, `pages_manage_posts` |
| Instagram | uses the same Facebook app (`FACEBOOK_*`) | — | `{API_URL}/api/v1/social-accounts/callback/instagram` | `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, `instagram_basic`, `instagram_content_publish` |
| LinkedIn | `LINKEDIN_CLIENT_ID`, `LINKEDIN_CLIENT_SECRET` | LinkedIn developer app | `{API_URL}/api/v1/social-accounts/callback/linkedin` | `openid`, `profile`, `email`, `w_member_social` |
| X | `X_CLIENT_ID`, `X_CLIENT_SECRET` | X developer app | `{API_URL}/api/v1/social-accounts/callback/x` | `users.read`, `tweet.read`, `tweet.write`, `offline.access` |
| Pinterest | `PINTEREST_CLIENT_ID`, `PINTEREST_CLIENT_SECRET` | Pinterest developer app | `{API_URL}/api/v1/social-accounts/callback/pinterest` | `user_accounts:read`, `pins:read`, `pins:write`, `boards:read`, `boards:write` |
| TikTok | `TIKTOK_CLIENT_KEY`, `TIKTOK_CLIENT_SECRET` | TikTok developer app | `{API_URL}/api/v1/social-accounts/callback/tiktok` | `user.info.basic`, `video.upload`, `video.list` |
| YouTube | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Google Cloud OAuth client | `{API_URL}/api/v1/social-accounts/callback/youtube` | `openid`, `profile`, `email`, `https://www.googleapis.com/auth/youtube.upload` |
| Test Network | `SOCIAL_TEST_PROVIDER=true` | — (local/test only, no developer app needed) | — | — |

Notes:

- `{API_URL}` is the Laravel app URL (`APP_URL` in `../api/.env`,
  e.g. `http://127.0.0.1:8000`) — register the redirect URI exactly
  as shown, per provider, in the provider's developer console. (It is
  the app URL, not `NEXT_PUBLIC_API_URL`, which already ends in
  `/api/v1`.)
- Facebook: `pages_manage_posts` needs app review before public use.
  Instagram requires a Business/Creator Instagram account linked to a
  Facebook Page; when a Facebook account has 2+ Pages the user picks
  one on `/app/accounts/connect/facebook` (Facebook) or
  `/app/accounts/connect/instagram` (Instagram) — the same picker serves
  both, and warns on Pages with no linked Instagram
  business account. X uses OAuth 2.0 with PKCE. TikTok's
  `video.upload` needs app review.
- Test Network: set `SOCIAL_TEST_PROVIDER=true` in `../api/.env`
  (local/test only). It appears on the accounts page as a dashed
  **TEST** card and connects instantly with no redirect and no real
  account — use it to exercise the connect → connected → disconnect
  flow without developer apps.
- Tokens are encrypted server-side and never leave the API: the
  browser only ever sees account names, usernames, avatars, statuses
  and expiry dates. The OAuth callback lands back on
  `/app/accounts?connected={provider}&result=success|error`, which
  toasts the outcome once and reloads the list from the API — the
  redirect itself grants nothing.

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
| `/app/billing/checkout` | Login-gated SSLCOMMERZ checkout form; on 201 redirects the browser to `checkout_url` — or, in dev-only test mode, shows a test-payment card with a **Pay (test)** button instead of redirecting |
| `/app/billing/status` | Login-gated return page; polls subscription + payments until verified, with trial and renew actions |
| `/app/accounts` | Login-gated social accounts: live provider states from the API, Connect (OAuth redirect or instant test connect), per-account Disconnect / Reconnect, token health pills |
| `/app/accounts/connect/[provider]` | Login-gated Facebook Page picker (reached from the OAuth callback when 2+ Pages exist); `facebook` or `instagram` |
| `/app/content` | Login-gated real composer (Module 12): text editor with emoji picker, hashtag chips, live character count and a live Facebook-style preview; up to 10 photos (JPEG/PNG/WebP/GIF, 10 MB each, reorderable) or one video (MP4/MOV/WebM, up to 250 MB) via `POST .../content/media` — never both; AI caption panel, publish-capable account picker, Post now / Schedule (workspace timezone) via `POST .../content/posts`, posts list with status pills, live-post links, Retry/Cancel/Delete. Gated on an active subscription or trial for the selected workspace — without one a blocker card names that workspace and offers Start a free trial / View plans instead of the composer. No AI image/video generation — that needs paid Gemini billing, not decided yet |
| `/app/business` | Login-gated business profile (Module 11 slice 1): the brand voice for the workspace — name, what it does, tone, audience — via `GET`/`PUT /workspaces/{id}/business-profile`; the API prepends it to every AI generation prompt for the workspace, so the content page's AI panel only needs the subject |
| `/app/campaigns` | Login-gated campaigns (Module 11 Phase 1 + Phase 2): list + create form (subject → how many posts, optional — blank = unlimited until Stop → hours interval, 1–24, default 2, with a free-tier estimate → connected social accounts) via `GET`/`POST /workspaces/{id}/campaigns`; detail at `/app/campaigns/[id]` generates drafts with AI (`POST .../generate`), then Approve / Reject / Regenerate each draft and Publish now once approved — or runs the auto loop with Start (`POST .../start`) / Stop (`POST .../stop`): one fresh post per interval, published automatically, progress shown as "Post 4 of 10 · next post in 1h 20m". The campaign form — and the composer on `/app/content` — are gated on an active subscription or trial for the selected workspace: without one a blocker card names that workspace and offers Start a free trial / View plans instead of the form. |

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
