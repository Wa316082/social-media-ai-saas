<?php

namespace Tests\Feature\Content;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Enums\BillingInterval;
use App\Enums\PlanFeature;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Jobs\GenerateAndPublishCampaignPostJob;
use App\Models\Campaign;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 2: automated campaign scheduling — interval validation,
 * unlimited mode, Start / Stop, auto-completion at total_posts,
 * next_run_at progression, no duplicate generation/publish on a
 * double run, credit exhaustion stopping the campaign, and jobs
 * actually landing on Redis.
 *
 * The queue runs sync in tests (phpunit.xml), so dispatching the due
 * command runs the auto job inline — a due run publishes for real
 * (stub AI + Test Network), which is exactly what the auto loop
 * must do. Tests that assert the dispatch itself use Queue::fake.
 */
class CampaignAutoSchedulingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('ai.stub', true);
        config()->set('social.test_provider', true);
    }

    // -- helpers (mirroring CampaignGenerationTest) ----------------------

    /** @return array{User, Workspace} */
    private function createWorkspace(string $timezone = 'UTC'): array
    {
        $owner = User::factory()->create();
        $id = \Illuminate\Support\Facades\DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'Auto Campaign Workspace',
            'slug' => 'auto-'.strtolower(Str::random(9)),
            'timezone' => $timezone,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, Workspace::query()->findOrFail($id)];
    }

    private function createSubscription(Workspace $workspace, ?int $scheduledLimit = 300, ?int $aiLimit = 100): WorkspaceSubscription
    {
        $plan = app(PlanCatalogService::class)->createDraft(CreatePlanData::fromArray([
            'code' => 'auto_'.strtolower(Str::random(6)),
            'name' => 'Auto Plan',
        ]));
        $price = app(PlanPriceCatalogService::class)->replaceActive($plan, CreatePlanPriceData::fromArray([
            'currency' => 'BDT', 'billing_interval' => 'monthly', 'amount_minor' => 4900,
        ]));
        app(PlanEntitlementService::class)->updateDraft($plan, [
            ['feature_key' => 'social_accounts.max', 'is_enabled' => true, 'limit_value' => 10],
            ['feature_key' => 'scheduled_posts.monthly', 'is_enabled' => true, 'limit_value' => $scheduledLimit],
            ['feature_key' => 'ai_text_credits.monthly', 'is_enabled' => true, 'limit_value' => $aiLimit],
        ]);
        app(PlanLifecycleService::class)->publish($plan);
        /** @var \App\Models\PlanPrice $price */
        $price = $price->refresh();

        $subscription = WorkspaceSubscription::create([
            'workspace_id' => $workspace->getKey(),
            'plan_id' => $plan->getKey(),
            'plan_price_id' => $price->getKey(),
            'status' => WorkspaceSubscriptionStatus::Active,
            'source' => 'provider',
            'currency' => 'BDT',
            'amount_minor' => 4900,
            'billing_interval' => BillingInterval::Monthly,
            'started_at' => now(),
            'current_period_starts_at' => now(),
            'current_period_ends_at' => now()->addDays(30),
        ]);
        foreach ([
            [PlanFeature::SocialAccounts, 10],
            [PlanFeature::ScheduledPosts, $scheduledLimit],
            [PlanFeature::AITextCredits, $aiLimit],
        ] as [$feature, $limit]) {
            $subscription->entitlements()->create([
                'feature_key' => $feature,
                'is_enabled' => true,
                'limit_value' => $limit,
            ]);
        }

        return $subscription;
    }

    private function createAccount(Workspace $workspace, User $owner, string $provider, array $overrides = []): SocialAccount
    {
        return SocialAccount::create(array_merge([
            'workspace_id' => $workspace->getKey(),
            'provider' => $provider,
            'provider_account_id' => $provider.'-account-1',
            'name' => ucfirst($provider).' Account',
            'username' => $provider.'-handle',
            'avatar_url' => null,
            'scopes' => ['pages_manage_posts'],
            'status' => 'connected',
            'access_token' => $provider.'-page-token-secret',
            'refresh_token' => $provider.'-refresh-token',
            'token_type' => 'Bearer',
            'expires_at' => now()->addDays(2),
            'metadata' => null,
            'last_refreshed_at' => now(),
            'last_error' => null,
            'is_test' => $provider === 'test',
            'connected_by' => $owner->getKey(),
        ], $overrides));
    }

    /** @return array{User, Workspace, SocialAccount} */
    private function setupWorkspace(?int $aiLimit = 100, ?int $scheduledLimit = 300): array
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, $scheduledLimit, $aiLimit);
        $account = $this->createAccount($workspace, $owner, 'test');

        return [$owner, $workspace, $account];
    }

    private function campaignsUrl(Workspace $workspace): string
    {
        return '/api/v1/workspaces/'.$workspace->public_id.'/campaigns';
    }

    private function createCampaign(User $owner, Workspace $workspace, SocialAccount $account, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($owner)->postJson($this->campaignsUrl($workspace), array_merge([
            'subject' => 'Summer sale for our bakery',
            'total_posts' => 2,
            'interval_hours' => 2,
            'social_account_ids' => [$account->getKey()],
        ], $overrides));
    }

    /** Create a campaign via the API and start it; returns the fresh model. */
    private function startedCampaign(User $owner, Workspace $workspace, SocialAccount $account, array $overrides = []): Campaign
    {
        $res = $this->createCampaign($owner, $workspace, $account, $overrides);
        $res->assertCreated();

        $campaign = Campaign::query()->findOrFail($res->json('data.campaign.id'));

        $start = $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/start'
        );
        $start->assertOk();

        return $campaign->fresh();
    }

    /** Force the campaign due, then run the due command (sync queue: the job runs inline). */
    private function runDue(Campaign $campaign): int
    {
        $campaign->update(['next_run_at' => now()->subMinute()]);

        return Artisan::call('campaigns:publish-due');
    }

    // -- start / stop -------------------------------------------------------

    public function test_start_sets_active_and_next_run_at_after_one_interval(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();

        $res = $this->createCampaign($owner, $workspace, $account, ['interval_hours' => 4]);
        $res->assertCreated();
        $campaign = Campaign::query()->findOrFail($res->json('data.campaign.id'));

        // Nothing is published on start — and no post exists yet.
        $start = $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/start'
        );
        $start->assertOk();
        $start->assertJsonPath('data.campaign.status', 'active');
        $this->assertDatabaseCount('posts', 0);

        $campaign = $campaign->fresh();
        $this->assertNotNull($campaign->next_run_at);
        // Due after one interval (4h), give or take a minute.
        $this->assertTrue($campaign->next_run_at->diffInMinutes(now()->addHours(4)) <= 1);

        // Starting an active campaign is a 422.
        $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/start'
        )->assertUnprocessable();
    }

    public function test_stop_halts_an_active_campaign_and_restart_works(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->startedCampaign($owner, $workspace, $account);

        $stop = $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/stop'
        );
        $stop->assertOk();
        $stop->assertJsonPath('data.campaign.status', 'stopped');
        $stop->assertJsonPath('data.campaign.next_run_at', null);

        // Stopping a stopped campaign is a 422; starting it again works.
        $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/stop'
        )->assertUnprocessable();

        $restart = $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/start'
        );
        $restart->assertOk();
        $restart->assertJsonPath('data.campaign.status', 'active');
        $this->assertNotNull($restart->json('data.campaign.next_run_at'));
    }

    public function test_start_refuses_non_startable_statuses(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->startedCampaign($owner, $workspace, $account);

        // A completed campaign cannot be restarted — its limit was reached.
        $campaign->update(['status' => Campaign::STATUS_COMPLETED, 'next_run_at' => null]);
        $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/start'
        )->assertUnprocessable();

        // A generating (manual batch) campaign cannot be started either.
        $campaign->update(['status' => Campaign::STATUS_GENERATING]);
        $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/start'
        )->assertUnprocessable();
    }

    // -- due command ----------------------------------------------------------

    public function test_due_command_dispatches_only_due_campaigns_and_advances_next_run_at(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->startedCampaign($owner, $workspace, $account);
        $other = $this->startedCampaign($owner, $workspace, $account, ['subject' => 'Other campaign']);

        Queue::fake();

        // Neither is due yet (next run is 2h out): nothing dispatches.
        Artisan::call('campaigns:publish-due');
        Queue::assertNothingPushed();

        // Make only the first one due.
        $campaign->update(['next_run_at' => now()->subMinute()]);
        Artisan::call('campaigns:publish-due');
        Queue::assertPushed(GenerateAndPublishCampaignPostJob::class, 1);
        Queue::assertPushed(GenerateAndPublishCampaignPostJob::class, fn ($job) => $job->campaignId === $campaign->getKey());

        // The claim advanced next_run_at by one interval — a second
        // run immediately after dispatches nothing (no double slot).
        $campaign = $campaign->fresh();
        $this->assertTrue($campaign->next_run_at->diffInMinutes(now()->addHours(2)) <= 1);
        Artisan::call('campaigns:publish-due');
        Queue::assertPushed(GenerateAndPublishCampaignPostJob::class, 1);

        // A stopped campaign that is due is never dispatched.
        $other->update(['status' => Campaign::STATUS_STOPPED, 'next_run_at' => now()->subMinute()]);
        Artisan::call('campaigns:publish-due');
        Queue::assertPushed(GenerateAndPublishCampaignPostJob::class, 1);
    }

    public function test_due_command_completes_a_campaign_already_at_its_limit(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->startedCampaign($owner, $workspace, $account, ['total_posts' => 1]);

        // One post already published (e.g. by hand) — the limit is met.
        Post::create([
            'workspace_id' => $workspace->getKey(),
            'author_id' => $owner->getKey(),
            'campaign_id' => $campaign->getKey(),
            'text' => 'Already live',
            'status' => Post::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
        $campaign->update(['next_run_at' => now()->subMinute()]);

        Queue::fake();
        Artisan::call('campaigns:publish-due');
        Queue::assertNothingPushed();

        $this->assertSame(Campaign::STATUS_COMPLETED, $campaign->fresh()->status);
        $this->assertNull($campaign->fresh()->next_run_at);
    }

    public function test_scheduler_lists_the_due_campaign_check_every_minute(): void
    {
        $exit = Artisan::call('schedule:list');
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('campaigns:publish-due', Artisan::output());
    }

    // -- auto loop (sync queue: the job runs inline) -------------------------

    public function test_auto_loop_publishes_one_fresh_post_per_interval_and_completes(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->startedCampaign($owner, $workspace, $account, ['total_posts' => 2]);

        // First interval: one post, published, campaign still active.
        $this->runDue($campaign);
        $campaign = $campaign->fresh();
        $this->assertSame(Campaign::STATUS_ACTIVE, $campaign->status);
        $this->assertSame(1, $campaign->publishedPosts()->count());
        $this->assertNotNull($campaign->next_run_at);
        $this->assertTrue($campaign->next_run_at->isFuture());

        $first = $campaign->posts()->first();
        $this->assertSame(Post::STATUS_PUBLISHED, $first->status);
        $this->assertNotNull($first->approved_at);
        $target = $first->targets()->first();
        $this->assertNotNull($target->provider_post_id);
        $this->assertStringContainsString('example.test', $target->provider_post_url);

        // Second interval: a second, DIFFERENT post — then completed.
        $this->runDue($campaign);
        $campaign = $campaign->fresh();
        $this->assertSame(Campaign::STATUS_COMPLETED, $campaign->status);
        $this->assertNull($campaign->next_run_at);
        $this->assertSame(2, $campaign->publishedPosts()->count());
        $texts = $campaign->posts()->pluck('text')->all();
        $this->assertNotSame($texts[0], $texts[1]);

        // A third run dispatches nothing — the campaign is done.
        $this->runDue($campaign);
        $this->assertSame(2, $campaign->fresh()->publishedPosts()->count());
    }

    public function test_double_due_run_publishes_only_once(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->startedCampaign($owner, $workspace, $account, ['total_posts' => 5]);

        // Two back-to-back runs with no time passing: the second finds
        // next_run_at already advanced, so only one post is ever made.
        $campaign->update(['next_run_at' => now()->subMinute()]);
        Artisan::call('campaigns:publish-due');
        Artisan::call('campaigns:publish-due');

        $this->assertSame(1, $campaign->fresh()->posts()->count());
        $this->assertSame(1, $campaign->fresh()->publishedPosts()->count());
    }

    public function test_unlimited_campaign_keeps_going_until_stop(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->startedCampaign($owner, $workspace, $account, ['total_posts' => null]);

        $this->runDue($campaign);
        $this->runDue($campaign->fresh());
        $campaign = $campaign->fresh();
        $this->assertSame(Campaign::STATUS_ACTIVE, $campaign->status);
        $this->assertSame(2, $campaign->publishedPosts()->count());

        $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/stop'
        )->assertOk();

        // Stopped: the due command leaves it alone.
        $this->runDue($campaign->fresh());
        $this->assertSame(2, $campaign->fresh()->publishedPosts()->count());
        $this->assertSame(Campaign::STATUS_STOPPED, $campaign->fresh()->status);
    }

    public function test_credit_exhaustion_stops_the_campaign_with_last_error(): void
    {
        // Only one AI generation allowed this month.
        [$owner, $workspace, $account] = $this->setupWorkspace(aiLimit: 1);
        $campaign = $this->startedCampaign($owner, $workspace, $account, ['total_posts' => 5]);

        $this->runDue($campaign);
        $this->assertSame(1, $campaign->fresh()->publishedPosts()->count());
        $this->assertSame(Campaign::STATUS_ACTIVE, $campaign->fresh()->status);

        // Second interval: no credits left — the campaign stops.
        $this->runDue($campaign->fresh());
        $campaign = $campaign->fresh();
        $this->assertSame(Campaign::STATUS_STOPPED, $campaign->status);
        $this->assertNull($campaign->next_run_at);
        $this->assertNotNull($campaign->last_error);
        $this->assertStringContainsString('AI text generation', $campaign->last_error);
        $this->assertSame(1, $campaign->publishedPosts()->count());

        // And it stays stopped: a further due run generates nothing.
        $campaign->update(['next_run_at' => now()->subMinute()]);
        Artisan::call('campaigns:publish-due');
        $this->assertSame(1, $campaign->fresh()->publishedPosts()->count());
    }

    // -- Redis ------------------------------------------------------------------

    public function test_jobs_land_on_redis_when_queue_connection_is_redis(): void
    {
        config()->set('queue.default', 'redis');
        Redis::connection()->flushdb();

        try {
            GenerateAndPublishCampaignPostJob::dispatch(0);

            // Laravel's Redis queue pushes onto the `queues:default` list.
            $this->assertGreaterThan(0, (int) Redis::connection()->llen('queues:default'));
        } finally {
            Redis::connection()->flushdb();
        }
    }
}
