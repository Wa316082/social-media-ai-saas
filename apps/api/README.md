# Socirova API — Module 10 notes (Facebook publisher, docs 6.1/6.2/7.2)

## Scheduling + auto-publish (run these on the host)

Scheduled posts are published by two pieces — neither is registered in
the Laravel scheduler, because no server cron is assumed:

```bash
# Every minute (Windows Task Scheduler / Laragon, or cron):
php artisan posts:publish-due
# And keep a queue worker running (QUEUE_CONNECTION=database):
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

## Timezones

`scheduled_at` is stored in UTC. The API accepts ISO 8601 with an
offset (converted to UTC) or a bare timestamp, which is read in the
workspace's own timezone (`workspace.timezone`) — never trusted as UTC.

## Facebook publishing

Graph v21.0, stored Page token, decrypted server-side only. Text-only →
`POST /{page-id}/feed`; one image → `POST /{page-id}/photos` (multipart).
More than one image: only the **first** image is published and the post
gets `publish_note` saying so (multi-photo is future work). Other
providers return an explicit "publishing not supported yet" failure.

## Media storage

Uploads live on the `public` disk under `social-media/{workspacePublicId}/`.
Production should move this to S3/cloud storage — the stored path shape
stays the same, only the disk changes.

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
