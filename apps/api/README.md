# Socirova API — Module 10 notes (Facebook publisher, docs 6.1/6.2/7.2)

## Scheduling + auto-publish (run these on the host)

Scheduled posts are published by two pieces:

```bash
# Every minute (Windows Task Scheduler / Laragon, or cron):
php artisan posts:publish-due
# And keep a queue worker running (QUEUE_CONNECTION=redis since Phase 2):
php artisan queue:work
```

`posts:publish-due` claims due posts (`scheduled`, `scheduled_at <= now`
UTC) one at a time and dispatches `PublishPostJob`; the job claims each
target (`pending`/`queued`/`failed` → `publishing`, rows locked) before
calling any provider, so a second worker or a second dispatch can never
publish the same target twice. Retry re-runs failed targets only — a
published target is never re-published.

**Known edge (future work — reconcile step):** if a provider call
succeeds but the response is lost (timeout after the post went live),
the target stays `publishing` and is never retried automatically.

## Phase 2 — automated campaigns + Redis queues

Campaigns can run on their own: pick an interval (1–24 hours, default
2), a post limit or blank for unlimited, press Start, and the loop
generates ONE fresh post per interval and publishes it automatically —
no manual approval in auto mode. The first post goes out after the
first interval, never on Start. Stop halts it; a limited campaign
completes itself after that many published posts. Credit (or post)
exhaustion mid-campaign stops it with `last_error` set.

The loop is driven by `campaigns:publish-due`, registered in the
Laravel scheduler (`routes/console.php`, every minute):

```bash
php artisan schedule:work
# — or a host entry, mirroring posts:publish-due:
# * * * * * php /path/to/apps/api/artisan campaigns:publish-due
```

### Redis (queue driver since Phase 2)

`QUEUE_CONNECTION=redis` (phpredis client) is the default in
`config/queue.php` and `.env.example`. The queue worker and the
scheduler must both be running or nothing auto-publishes.

**On this VM / Linux:** install the server and the PHP extension,
then start Redis:

```bash
sudo apt-get install redis-server php8.3-redis
sudo service redis-server start   # or: redis-server --daemonize yes
```

**On Windows / Laragon:** Laragon Full ships the Redis server binary
(`C:\laragon\bin\redis\...\redis-server.exe`, port 6379 — enable it
under Preferences → Services & Ports), BUT the PHP extension does NOT
come with Laragon. Download `php_redis.dll` from PECL
(pecl.php.net/package/redis), picking the build that matches your PHP
version (check it on the Laragon dashboard) and thread safety (TS vs
NTS — also shown on the dashboard), copy it into your PHP `ext`
folder (e.g. `C:\laragon\bin\php\php-8.3.x\ext`), add
`extension=php_redis.dll` to `php.ini`, and restart Laragon. Then set
in `apps/api/.env`:

```dotenv
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```

(Alternative if the DLL is a hassle: Predis, a pure-PHP client —
`composer require predis/predis` and `REDIS_CLIENT=predis`. The
database queue driver still works too, but Phase 2 was built for
Redis.)

## Timezones

`scheduled_at` is stored in UTC. The API accepts ISO 8601 with an
offset (converted to UTC) or a bare timestamp, which is read in the
workspace's own timezone (`workspace.timezone`) — never trusted as UTC.

## Facebook publishing

Graph v21.0, stored Page token, decrypted server-side only. Text-only →
`POST /{page-id}/feed`; video → `POST /{page-id}/videos` (multipart,
`description` + `title` = first 100 chars of the text, or
`Socirova post` when empty); one or more images → each image uploaded
unpublished (`POST /{page-id}/photos`, `published: false`), then one
feed post carrying them all (`attached_media: [{media_fbid}]` as JSON).
Other providers return an explicit "publishing not supported yet"
failure.

**Graph v21.0 expires Jan 21, 2027** (v27.0 is current as of Nov 2026).
The version is pinned on purpose in Module 12 — bumping it is a
separate job before that date, not part of this module.

## Media storage

Uploads live on the `public` disk under `social-media/{workspacePublicId}/`.
Images: jpeg/png/webp/gif, max 10 MB. Video: mp4/mov/webm, max 250 MB —
one video per post, and a video post has no photos (enforced in
`PostService::createPost`, 422 otherwise). Production should move this
to S3/cloud storage — the stored path shape stays the same, only the
disk changes.

**Deployment note (Laragon / any PHP host):** a 250 MB video upload
needs `upload_max_filesize` and `post_max_size` raised above 250 MB in
`php.ini` (e.g. `upload_max_filesize = 300M`, `post_max_size = 320M`),
then restart the web server / PHP. With the stock 2 MB/8 MB limits the
upload is rejected by PHP before Laravel ever sees it.

## AI text

`POST /ai/generate-text` resolves drivers in this order: the stub when
`AI_STUB=true` **and** `APP_ENV` is `local`/`testing` (production flag
silently OFF); else Gemini when `GEMINI_API_KEY` is set (model
`GEMINI_TEXT_MODEL`, default `gemini-3.8-flash`); else OpenAI
(`OPENAI_API_KEY`, model `OPENAI_TEXT_MODEL`, default `gpt-4o-mini`).
Without any key the endpoint answers 422, never 500. A provider
failure answers 502 — except a Gemini 429 (free-tier quota), which
answers 429.

Gemini is the free tier: get a key at Google AI Studio
(aistudio.google.com), no credit card, and set `AI_STUB=false` — while
the stub is on it always wins. `gemini-3.8-flash` is the current
free-tier Flash model (verified 2026-12-02; `gemini-2.5-flash` is
deprecated and restricted to existing users). Exact per-project limits
are shown in AI Studio — Google no longer publishes per-model numbers;
recent reports put Flash around 5 requests/minute and ~20/day, so
expect 429s on heavy testing. Free-tier prompts may be used by Google
to improve its products — don't send private customer data.

## Campaigns (Module 11 Phase 1)

A campaign is a subject + a fixed number of posts to generate
(`total_posts`, REQUIRED 1–50 — blank or missing is a 422, no
unlimited in Phase 1) for a set of social accounts, approved by hand
before publishing. Lifecycle: `draft` → `generating` → 
`awaiting_approval` → `ready` (no unapproved drafts left).

- `POST /workspaces/{id}/campaigns` — create (owner-only; needs an
  active subscription/trial — the `scheduled_posts.monthly` allowance
  must be enabled, access check only). `subject` ≤ 2000,
  `social_account_ids` must belong to this workspace.
- `GET /workspaces/{id}/campaigns` — list, newest first.
- `GET /workspaces/{id}/campaigns/{campaignId}` — one campaign plus
  its generated posts.
- `DELETE /workspaces/{id}/campaigns/{campaignId}` — deletes the
  campaign and its still-pending drafts; approved/published posts are
  detached (their `campaign_id` is nulled), never deleted.
- `POST /workspaces/{id}/campaigns/{campaignId}/generate` — draft
  only (else 422). Flips the campaign to `generating`, dispatches
  `GenerateCampaignPostsJob` and answers 202 — generation never runs
  in the HTTP request. Keep a queue worker running (see above);
  `QUEUE_CONNECTION=redis` since Phase 2.
- `POST .../campaigns/{campaignId}/posts/{postId}/approve` — sets
  `approved_at`; when the last pending draft is decided the campaign
  becomes `ready`.
- `POST .../posts/{postId}/reject` — deletes the unapproved draft;
  same ready recompute.
- `POST .../posts/{postId}/regenerate` — unapproved drafts only,
  costs one AI text credit (422 when exhausted); replaces the text
  and `ai_generation_id` with a fresh generation.

The job (`App\Jobs\GenerateCampaignPostsJob`, tries 3, backoff
60/300/900s) re-checks AI text credits before EACH generation and
stops on exhaustion, keeping what was generated and recording the
message in `last_error` with status `awaiting_approval`. Each prompt
carries a variation marker ("(post variation i of n)") so drafts
differ; the business profile is prepended automatically. A provider
failure is not swallowed — the job fails and the queue retries it,
resuming after the drafts already produced. `publish-now` refuses an
unapproved campaign draft with 422 "Approve this post first";
hand-written posts are unaffected. Automatic scheduling / auto-publish
is Phase 2.

## Business profile (Module 11 slice 1)

One brand-voice row per workspace (`business_profiles`, unique on
`workspace_id`): business name, what the business does, tone, target
audience — all optional, owner-only.

- `GET /workspaces/{id}/business-profile` — the profile, or null
  fields when none exists yet (never a 404).
- `PUT /workspaces/{id}/business-profile` — upserts the row
  (business_name ≤ 255, description ≤ 2000, tone ≤ 100,
  target_audience ≤ 1000; empty strings are stored as null).

`AiGenerationService` prepends the profile to the prompt **sent to
the driver only**, as one compact block ("Business context — Name: X.
About: Y. Tone: Z. Audience: W." + the user prompt); a missing or
all-empty profile changes nothing. The `ai_generations` row still
stores the user's original prompt. Staff can audit profiles in the
read-only Filament `BusinessProfileResource` (list + view only).

## Entitlements (real counts, not the ledger)

`scheduled_posts.monthly` counts posts created this calendar month and
`ai_text_credits.monthly` counts `ai_generations` rows this month. These
are real row counts, but they are NOT the atomic usage ledger from docs
4.7.6 — concurrent requests could still race past the limit by one.

---

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
