<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Throttle hotfix (2026-12-02): the old numeric `throttle:10,1` built its
 * cache key from the authenticated user id ONLY, so every throttled route
 * shared ONE 10-requests/minute bucket per user. A dashboard load plus
 * the billing status page polling every 3s emptied it and every page
 * started answering 429. Named limiters (`api-read` 120/min, `api-write`
 * 60/min) key each route separately, so normal navigation can never 429
 * while real abuse protection remains.
 */
class ThrottleTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{User, Workspace} */
    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $id = DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'Throttle Workspace',
            'slug' => 'thr-'.strtolower(Str::random(9)),
            'timezone' => 'UTC',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $workspace = Workspace::query()->findOrFail($id);

        // Real provisioning makes the creator an active Owner member;
        // WorkspacePolicy::view requires that membership row.
        DB::table('workspace_members')->insert([
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, $workspace];
    }

    public function test_dashboard_load_many_reads_across_routes_all_succeed(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $id = $workspace->public_id;

        // A dashboard load fires ~6–10 calls; 36 reads across 9 distinct
        // routes must all succeed — under the old shared 10/min bucket
        // the 11th call already answered 429.
        $routes = [
            '/api/v1/user',
            '/api/v1/workspaces',
            "/api/v1/workspaces/{$id}",
            '/api/v1/billing/plans',
            "/api/v1/workspaces/{$id}/billing/subscription",
            "/api/v1/workspaces/{$id}/billing/payments",
            "/api/v1/workspaces/{$id}/billing/history",
            "/api/v1/workspaces/{$id}/social-accounts",
            "/api/v1/workspaces/{$id}/content/posts",
        ];

        for ($round = 0; $round < 4; $round++) {
            foreach ($routes as $route) {
                $this->actingAs($owner)->getJson($route)->assertOk();
            }
        }
    }

    public function test_billing_status_polling_like_the_frontend_does_not_429(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $id = $workspace->public_id;

        // The status page polls subscription + payments every 3s: 2 calls
        // per 3s = 40/min against those two routes. 25 rounds (50 calls)
        // must all succeed.
        for ($i = 0; $i < 25; $i++) {
            $this->actingAs($owner)
                ->getJson("/api/v1/workspaces/{$id}/billing/subscription")
                ->assertOk();
            $this->actingAs($owner)
                ->getJson("/api/v1/workspaces/{$id}/billing/payments")
                ->assertOk();
        }
    }

    public function test_hammering_one_route_does_not_rate_limit_other_routes(): void
    {
        [$owner, $workspace] = $this->createWorkspace();

        // 120 reads of one route are allowed; the 121st is limited.
        for ($i = 0; $i < 120; $i++) {
            $this->actingAs($owner)->getJson('/api/v1/workspaces')->assertOk();
        }

        $this->actingAs($owner)->getJson('/api/v1/workspaces')->assertStatus(429);

        // A different route has its own bucket and still answers.
        $this->actingAs($owner)->getJson('/api/v1/billing/plans')->assertOk();
        $this->actingAs($owner)->getJson('/api/v1/user')->assertOk();
    }

    public function test_write_burst_past_sixty_per_minute_is_rate_limited(): void
    {
        [$owner] = $this->createWorkspace();

        // Empty body fails validation (422) — but the throttle counts the
        // attempt before validation runs, so 60 attempts pass the limiter
        // and the 61st is rate-limited.
        for ($i = 0; $i < 60; $i++) {
            $this->actingAs($owner)->postJson('/api/v1/workspaces', [])->assertStatus(422);
        }

        $this->actingAs($owner)->postJson('/api/v1/workspaces', [])->assertStatus(429);

        // The write bucket does not touch the read buckets.
        $this->actingAs($owner)->getJson('/api/v1/workspaces')->assertOk();
    }

    public function test_login_is_still_capped_at_five_per_minute(): void
    {
        User::factory()->create(['email' => 'customer@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'customer@example.com',
                'password' => 'wrong-password',
            ])->assertUnauthorized();
        }

        // 6th attempt in the same minute is rate-limited.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'customer@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }
}
