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
use App\Jobs\GenerateCampaignPostsJob;
use App\Models\AiGeneration;
use App\Models\Campaign;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Module 11 Phase 1: campaigns — creation validation + subscription
 * gate, queued AI generation (stub driver, no real provider call),
 * manual approve / reject / regenerate, credit exhaustion mid-loop,
 * and the publish-now approval guard.
 *
 * The queue runs sync in tests (phpunit.xml), so the generate endpoint
 * would run the job inline — tests that assert the dispatch itself use
 * Queue::fake, and tests that assert the generated drafts call the
 * job's handle() directly.
 */
class CampaignGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('ai.stub', true);
        config()->set('social.test_provider', true);
    }

    // -- helpers (copied from ContentPublishingTest / GeminiTextGenerationTest) --

    /** @return array{User, Workspace} */
    private function createWorkspace(string $timezone = 'UTC'): array
    {
        $owner = User::factory()->create();
        $id = \Illuminate\Support\Facades\DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'Campaign Workspace',
            'slug' => 'campaign-'.strtolower(Str::random(9)),
            'timezone' => $timezone,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, Workspace::query()->findOrFail($id)];
    }

    /**
     * Active subscription with the content entitlements.
     * $scheduledLimit/$aiLimit null = unlimited.
     */
    private function createSubscription(Workspace $workspace, ?int $scheduledLimit = 300, ?int $aiLimit = 100): WorkspaceSubscription
    {
        $plan = app(PlanCatalogService::class)->createDraft(CreatePlanData::fromArray([
            'code' => 'campaign_'.strtolower(Str::random(6)),
            'name' => 'Campaign Plan',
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
            'total_posts' => 3,
            'social_account_ids' => [$account->getKey()],
        ], $overrides));
    }

    /** Create a campaign via the API, then run the generation job synchronously. */
    private function generatedCampaign(User $owner, Workspace $workspace, SocialAccount $account, array $overrides = []): Campaign
    {
        $res = $this->createCampaign($owner, $workspace, $account, $overrides);
        $res->assertCreated();

        $campaign = Campaign::query()->findOrFail($res->json('data.campaign.id'));
        $campaign->update(['status' => Campaign::STATUS_GENERATING]);
        (new GenerateCampaignPostsJob($campaign->getKey()))->handle();

        return $campaign->fresh();
    }

    // -- creation -----------------------------------------------------------

    public function test_create_with_subscription_returns_201_draft(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();

        $res = $this->createCampaign($owner, $workspace, $account);

        $res->assertCreated();
        $res->assertJsonPath('data.campaign.status', 'draft');
        $res->assertJsonPath('data.campaign.subject', 'Summer sale for our bakery');
        $res->assertJsonPath('data.campaign.total_posts', 3);
        $res->assertJsonPath('data.campaign.generated_count', 0);
        $res->assertJsonPath('data.campaign.approved_count', 0);
        $this->assertDatabaseHas('campaigns', [
            'workspace_id' => $workspace->getKey(),
            'subject' => 'Summer sale for our bakery',
            'total_posts' => 3,
            'status' => 'draft',
        ]);
    }

    public function test_create_validation_rejects_bad_total_posts_subject_and_accounts(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        [$otherOwner, $otherWorkspace] = $this->createWorkspace();
        $this->createSubscription($otherWorkspace);
        $otherAccount = $this->createAccount($otherWorkspace, $otherOwner, 'test');

        // Phase 2: total_posts is OPTIONAL — blank / null / missing
        // means unlimited (runs until Stop), so those are 201s now;
        // only out-of-range numbers (0, 51) are still 422s.
        $this->createCampaign($owner, $workspace, $account, ['total_posts' => ''])
            ->assertCreated()
            ->assertJsonPath('data.campaign.total_posts', null);
        $this->createCampaign($owner, $workspace, $account, ['total_posts' => null])
            ->assertCreated()
            ->assertJsonPath('data.campaign.total_posts', null);
        $res = $this->actingAs($owner)->postJson($this->campaignsUrl($workspace), [
            'subject' => 'No total',
            'social_account_ids' => [$account->getKey()],
        ]);
        $res->assertCreated();
        $res->assertJsonPath('data.campaign.total_posts', null);
        $this->createCampaign($owner, $workspace, $account, ['total_posts' => 0])
            ->assertUnprocessable();
        $this->createCampaign($owner, $workspace, $account, ['total_posts' => 51])
            ->assertUnprocessable();
        // interval_hours: 0 and 25 are 422s; a missing value defaults to 2.
        $this->createCampaign($owner, $workspace, $account, ['interval_hours' => 0])
            ->assertUnprocessable();
        $this->createCampaign($owner, $workspace, $account, ['interval_hours' => 25])
            ->assertUnprocessable();
        $this->createCampaign($owner, $workspace, $account, ['interval_hours' => 4])
            ->assertCreated()
            ->assertJsonPath('data.campaign.interval_hours', 4);
        $this->createCampaign($owner, $workspace, $account)
            ->assertCreated()
            ->assertJsonPath('data.campaign.interval_hours', 2);

        $this->createCampaign($owner, $workspace, $account, ['subject' => ''])
            ->assertUnprocessable();
        $this->createCampaign($owner, $workspace, $account, ['subject' => null])
            ->assertUnprocessable();
        // Unknown account, and an account from another workspace.
        $this->createCampaign($owner, $workspace, $account, ['social_account_ids' => [999999]])
            ->assertUnprocessable();
        $this->createCampaign($owner, $workspace, $account, ['social_account_ids' => [$otherAccount->getKey()]])
            ->assertUnprocessable();
        $this->createCampaign($owner, $workspace, $account, ['social_account_ids' => []])
            ->assertUnprocessable();

        $this->assertDatabaseCount('campaigns', 5);
    }

    public function test_create_without_subscription_is_422_with_subscription_message(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $account = $this->createAccount($workspace, $owner, 'test');

        $res = $this->createCampaign($owner, $workspace, $account);

        $res->assertUnprocessable();
        $res->assertJsonPath('errors.workspace.0', 'An active subscription or trial is required');
        $this->assertDatabaseCount('campaigns', 0);
    }

    public function test_list_and_show_are_newest_first_and_scoped_to_workspace(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $first = $this->createCampaign($owner, $workspace, $account, ['subject' => 'First']);
        $second = $this->createCampaign($owner, $workspace, $account, ['subject' => 'Second']);

        $list = $this->actingAs($owner)->getJson($this->campaignsUrl($workspace));
        $list->assertOk();
        $list->assertJsonPath('data.campaigns.data.0.subject', 'Second');
        $list->assertJsonPath('data.campaigns.data.1.subject', 'First');
        $list->assertJsonPath('data.campaigns.total', 2);

        $show = $this->actingAs($owner)->getJson($this->campaignsUrl($workspace).'/'.$second->json('data.campaign.id'));
        $show->assertOk();
        $show->assertJsonPath('data.campaign.subject', 'Second');
        $show->assertJsonPath('data.posts', []);

        // Another workspace's campaign id is a 404, never a leak.
        [$otherOwner, $otherWorkspace] = $this->createWorkspace();
        $this->actingAs($otherOwner)->getJson($this->campaignsUrl($otherWorkspace).'/'.$first->json('data.campaign.id'))
            ->assertNotFound();
    }

    public function test_delete_removes_pending_drafts_and_detaches_decided_posts(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->generatedCampaign($owner, $workspace, $account);
        $posts = Post::query()->where('campaign_id', $campaign->getKey())->get();
        $this->assertCount(3, $posts);

        // Approve one post first: it must survive the delete, detached.
        $approved = $posts[0];
        $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/posts/'.$approved->getKey().'/approve'
        )->assertOk();

        $res = $this->actingAs($owner)->deleteJson($this->campaignsUrl($workspace).'/'.$campaign->getKey());
        $res->assertOk();

        $this->assertDatabaseMissing('campaigns', ['id' => $campaign->getKey()]);
        $this->assertDatabaseMissing('posts', ['id' => $posts[1]->getKey()]);
        $this->assertDatabaseMissing('posts', ['id' => $posts[2]->getKey()]);
        $this->assertDatabaseHas('posts', ['id' => $approved->getKey(), 'campaign_id' => null]);
    }

    // -- generation -----------------------------------------------------------

    public function test_generate_dispatches_job_and_returns_202(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $res = $this->createCampaign($owner, $workspace, $account);
        $campaignId = $res->json('data.campaign.id');

        Queue::fake();

        $gen = $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaignId.'/generate'
        );

        $gen->assertStatus(202);
        $gen->assertJsonPath('data.campaign.status', 'generating');
        Queue::assertPushed(GenerateCampaignPostsJob::class, fn ($job) => $job->campaignId === $campaignId);
        // With the queue faked the job did not run: still generating.
        $this->assertSame('generating', Campaign::query()->findOrFail($campaignId)->status);
    }

    public function test_generate_job_creates_distinct_drafts_and_marks_awaiting_approval(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();

        $campaign = $this->generatedCampaign($owner, $workspace, $account);

        $this->assertSame('awaiting_approval', $campaign->status);
        $this->assertNull($campaign->last_error);

        $posts = Post::query()->where('campaign_id', $campaign->getKey())->latest('id')->get();
        $this->assertCount(3, $posts);

        foreach ($posts as $post) {
            $this->assertSame('draft', $post->status);
            $this->assertNotNull($post->ai_generation_id);
            $this->assertNull($post->approved_at);
            $this->assertNotEmpty($post->text);
        }

        // Freshness: every draft's text is different.
        $texts = $posts->pluck('text')->all();
        $this->assertCount(3, array_unique($texts));
        $this->assertSame(3, AiGeneration::query()->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_generate_on_non_draft_campaign_is_422_and_generate_twice_is_422(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->generatedCampaign($owner, $workspace, $account);
        $this->assertSame('awaiting_approval', $campaign->status);

        $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/generate'
        )->assertUnprocessable();

        // A second generate after a fresh draft campaign has already
        // been generated once is the same 422 (tested above); a
        // generating campaign is likewise not draft.
        $res = $this->createCampaign($owner, $workspace, $account);
        $draftId = $res->json('data.campaign.id');
        Campaign::query()->whereKey($draftId)->update(['status' => Campaign::STATUS_GENERATING]);
        $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$draftId.'/generate'
        )->assertUnprocessable();
    }

    public function test_exhaustion_mid_loop_keeps_what_was_generated(): void
    {
        // AI limit 2, total_posts 5: the job stops after 2 drafts.
        [$owner, $workspace, $account] = $this->setupWorkspace(aiLimit: 2);

        $campaign = $this->generatedCampaign($owner, $workspace, $account, ['total_posts' => 5]);

        $this->assertSame('awaiting_approval', $campaign->status);
        $this->assertNotNull($campaign->last_error);
        $this->assertStringContainsString('AI text generation', $campaign->last_error);
        $this->assertSame(2, Post::query()->where('campaign_id', $campaign->getKey())->count());
        $this->assertSame(2, AiGeneration::query()->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_generate_job_returns_silently_for_missing_or_non_generating_campaign(): void
    {
        (new GenerateCampaignPostsJob(999999))->handle();
        $this->assertTrue(true); // No exception: silently skipped.

        [$owner, $workspace, $account] = $this->setupWorkspace();
        $res = $this->createCampaign($owner, $workspace, $account);
        $campaignId = $res->json('data.campaign.id');
        // Still draft — the job must not generate.
        (new GenerateCampaignPostsJob($campaignId))->handle();
        $this->assertSame(0, Post::query()->where('campaign_id', $campaignId)->count());
        $this->assertSame('draft', Campaign::query()->findOrFail($campaignId)->status);
    }

    // -- approval -----------------------------------------------------------

    public function test_approve_sets_approved_at_and_last_approval_makes_campaign_ready(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->generatedCampaign($owner, $workspace, $account);
        $posts = Post::query()->where('campaign_id', $campaign->getKey())->get();

        $first = $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/posts/'.$posts[0]->getKey().'/approve'
        );
        $first->assertOk();
        $first->assertJsonPath('data.post.approved_at', fn ($value) => $value !== null);
        $this->assertSame('awaiting_approval', $campaign->fresh()->status);

        foreach ([$posts[1], $posts[2]] as $post) {
            $this->actingAs($owner)->postJson(
                $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/posts/'.$post->getKey().'/approve'
            )->assertOk();
        }

        $this->assertSame('ready', $campaign->fresh()->status);
    }

    public function test_approve_rejects_post_from_another_campaign_with_404(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->generatedCampaign($owner, $workspace, $account);
        $other = $this->generatedCampaign($owner, $workspace, $account);
        $foreignPost = Post::query()->where('campaign_id', $other->getKey())->firstOrFail();

        $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/posts/'.$foreignPost->getKey().'/approve'
        )->assertNotFound();
    }

    public function test_reject_deletes_draft_and_last_reject_makes_campaign_ready(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->generatedCampaign($owner, $workspace, $account);
        $posts = Post::query()->where('campaign_id', $campaign->getKey())->get();

        $res = $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/posts/'.$posts[0]->getKey().'/reject'
        );
        $res->assertOk();
        $this->assertDatabaseMissing('posts', ['id' => $posts[0]->getKey()]);
        $this->assertSame('awaiting_approval', $campaign->fresh()->status);

        // Reject the rest: nothing pending is left, so it becomes ready.
        foreach ([$posts[1], $posts[2]] as $post) {
            $this->actingAs($owner)->postJson(
                $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/posts/'.$post->getKey().'/reject'
            )->assertOk();
        }

        $this->assertSame('ready', $campaign->fresh()->status);
        $this->assertSame(0, Post::query()->where('campaign_id', $campaign->getKey())->count());
    }

    public function test_regenerate_replaces_text_and_generation_and_consumes_a_credit(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->generatedCampaign($owner, $workspace, $account);
        $post = Post::query()->where('campaign_id', $campaign->getKey())->firstOrFail();
        $oldText = $post->text;
        $oldGenerationId = $post->ai_generation_id;
        $generationsBefore = AiGeneration::query()->where('workspace_id', $workspace->getKey())->count();

        $res = $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/posts/'.$post->getKey().'/regenerate'
        );

        $res->assertOk();
        $fresh = $post->fresh();
        $this->assertNotSame($oldText, $fresh->text);
        $this->assertNotSame($oldGenerationId, $fresh->ai_generation_id);
        $this->assertNull($fresh->approved_at);
        $this->assertSame($generationsBefore + 1, AiGeneration::query()->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame('awaiting_approval', $campaign->fresh()->status);
    }

    public function test_regenerate_with_exhausted_credits_is_422(): void
    {
        // AI limit 1: the single generation uses the only credit, so a
        // regeneration has none left.
        [$owner, $workspace, $account] = $this->setupWorkspace(aiLimit: 1);
        $campaign = $this->generatedCampaign($owner, $workspace, $account, ['total_posts' => 1]);
        $post = Post::query()->where('campaign_id', $campaign->getKey())->firstOrFail();

        $res = $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/posts/'.$post->getKey().'/regenerate'
        );

        $res->assertUnprocessable();
        $this->assertSame($post->text, $post->fresh()->text);
    }

    // -- publish guard ------------------------------------------------------

    public function test_publish_now_blocked_until_approved_then_publishes_via_test_network(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();
        $campaign = $this->generatedCampaign($owner, $workspace, $account, ['total_posts' => 1]);
        $post = Post::query()->where('campaign_id', $campaign->getKey())->firstOrFail();
        $publishUrl = '/api/v1/workspaces/'.$workspace->public_id.'/content/posts/'.$post->getKey().'/publish-now';

        $blocked = $this->actingAs($owner)->postJson($publishUrl);
        $blocked->assertUnprocessable();
        $blocked->assertJsonPath('errors.status.0', 'Approve this post first');

        $this->actingAs($owner)->postJson(
            $this->campaignsUrl($workspace).'/'.$campaign->getKey().'/posts/'.$post->getKey().'/approve'
        )->assertOk();

        // Queue is sync in tests, so publish-now runs PublishPostJob
        // inline and the test-network target publishes.
        $published = $this->actingAs($owner)->postJson($publishUrl);
        $published->assertOk();
        $this->assertSame('published', $post->fresh()->status);
        $this->assertSame(
            'published',
            $post->fresh()->targets()->firstOrFail()->status,
        );
    }

    public function test_publish_now_guard_does_not_affect_hand_written_posts(): void
    {
        [$owner, $workspace, $account] = $this->setupWorkspace();

        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/'.$workspace->public_id.'/content/posts',
            ['text' => 'Hand-written post', 'social_account_ids' => [$account->getKey()]],
        );
        $res->assertCreated();
        $postId = $res->json('data.post.id');

        $published = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/'.$workspace->public_id.'/content/posts/'.$postId.'/publish-now'
        );
        $published->assertOk();
        $this->assertSame('published', Post::query()->findOrFail($postId)->status);
    }
}
