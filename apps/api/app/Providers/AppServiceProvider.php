<?php

namespace App\Providers;

use App\Domain\Billing\SslCommerz\Contracts\SslCommerzGateway;
use App\Domain\Billing\SslCommerz\Gateways\HttpSslCommerzGateway;
use App\Models\BillingSslcommerzFulfillment;
use App\Models\PlatformStaff;
use App\Policies\BillingSslcommerzFulfillmentPolicy;
use App\Policies\PlatformStaffPolicy;
use Illuminate\Support\ServiceProvider;
use App\Domain\Administration\Services\PlatformAccessService;
use App\Enums\PlatformPermission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use App\Models\Plan;
use App\Policies\PlanPolicy;
use App\Models\WorkspaceSubscription;
use App\Policies\WorkspaceSubscriptionPolicy;
use App\Models\BillingInvoice;
use App\Policies\BillingInvoicePolicy;
use App\Models\BillingRenewalOrder;
use App\Policies\BillingRenewalOrderPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SslCommerzGateway::class, HttpSslCommerzGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(
            Plan::class,
            PlanPolicy::class,
            PlatformStaff::class,
            PlatformStaffPolicy::class,
            WorkspaceSubscription::class,
            WorkspaceSubscriptionPolicy::class,
            BillingSslcommerzFulfillment::class,
            BillingSslcommerzFulfillmentPolicy::class,
            BillingInvoice::class,
            BillingInvoicePolicy::class,
            BillingRenewalOrder::class,
            BillingRenewalOrderPolicy::class
        );
        foreach (PlatformPermission::cases() as $permission) {
            Gate::define(
                $permission->ability(),
                fn (User $user): bool =>
                app(PlatformAccessService::class)->allows($user, $permission)
            );
        }

        $this->registerApiRateLimiters();
    }

    /**
     * API rate limits (throttle hotfix, 2026-12-02).
     *
     * WHY NAMED LIMITERS: Laravel's numeric throttle (`throttle:10,1`)
     * builds its cache key from the authenticated user id ONLY
     * (ThrottleRequests::resolveRequestSignature), so EVERY route sharing
     * `throttle:10,1` shared ONE 10-requests/minute bucket per user. A
     * dashboard load fires ~6–10 API calls and the billing status page
     * polls subscription + payments every 3s (40/min), so ordinary
     * clicking emptied the bucket and every page started answering 429
     * until the minute passed. Named limiters prefix the cache key with
     * the limiter name, and the key below also carries the route, so
     * each route has its own bucket: hammering one route can never 429
     * a different one, and a normal page load stays far under its caps.
     *
     * Caps: reads 120/min per route (a whole dashboard load is ~10
     * calls; the 3s status poll is 40/min against one route), writes
     * 60/min per route (still real abuse protection — and the monthly
     * entitlement guards still cap billable actions like AI generations
     * and posts). Auth stays strict: register + login share 5/min per
     * IP, exactly as `throttle:5,1` behaved before.
     */
    private function registerApiRateLimiters(): void
    {
        // Reads: 120/min per user, per route.
        RateLimiter::for('api-read', fn (Request $request) =>
            Limit::perMinute(120)->by(self::throttleKey($request)));

        // Writes: 60/min per user, per route.
        RateLimiter::for('api-write', fn (Request $request) =>
            Limit::perMinute(60)->by(self::throttleKey($request)));

        // Auth: 5/min per IP, register + login share one bucket —
        // the same brute-force protection `throttle:5,1` gave before.
        RateLimiter::for('auth', fn (Request $request) =>
            Limit::perMinute(5)->by($request->ip()));

        // Provider callbacks (no auth:sanctum): per-IP caps matching
        // the old numeric limits.
        RateLimiter::for('oauth-callback', fn (Request $request) =>
            Limit::perMinute(30)->by($request->ip()));

        RateLimiter::for('sslcommerz', fn (Request $request) =>
            Limit::perMinute(120)->by($request->ip()));
    }

    /**
     * Per-route throttle key: authenticated user id (or client IP for
     * guests) + HTTP method + route URI pattern (e.g.
     * `api/v1/workspaces/{workspacePublicId}/billing/subscription`).
     * The URI pattern — not the resolved path — keeps one workspace's
     * polling in the same bucket as another's, and keeps GET and POST
     * on the same URI apart.
     */
    private static function throttleKey(Request $request): string
    {
        $who = $request->user()?->getAuthIdentifier() ?? $request->ip();
        $route = $request->route()?->uri() ?? $request->path();

        return $who.'|'.$request->method().'|'.$route;
    }
}
