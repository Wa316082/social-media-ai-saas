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
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Module 10 (docs 6.2/7.2): content posts, Facebook publishing,
 * scheduling + auto-publish, entitlements, media upload.
 *
 * All provider HTTP is faked — no real Facebook call is ever made.
 * The queue runs sync in tests (phpunit.xml), so publish-now and
 * publish-due publish inline.
 */
class ContentPublishingTest extends TestCase
{
    use RefreshDatabase;

    /** When set, the faked Facebook feed endpoint answers with this Graph error instead of success. */
    private ?array $feedError = null;

    /** When set, the faked Facebook photos endpoint answers with this Graph error instead of success. */
    private ?array $photosError = null;

    /** When set, the faked Facebook videos endpoint answers with this Graph error instead of success. */
    private ?array $videoError = null;

    /** Counter so each faked unpublished photo upload gets a distinct id. */
    private int $photoSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->feedError = null;
        $this->photosError = null;
        $this->videoError = null;
        $this->photoSeq = 0;
        config()->set('social.test_provider', true);
        config()->set('ai.stub', false);
        config()->set('ai.openai.api_key', null);
        $this->fakeFacebook();
    }

    // -- helpers ------------------------------------------------------------

    /** @return array{User, Workspace} */
    private function createWorkspace(string $timezone = 'UTC'): array
    {
        $owner = User::factory()->create();
        $id = \Illuminate\Support\Facades\DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'Content Workspace',
            'slug' => 'content-'.strtolower(Str::random(9)),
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
            'code' => 'content_'.strtolower(Str::random(6)),
            'name' => 'Content Plan',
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
            'provider_account_id' => $provider === 'facebook' ? 'fb-page-123' : $provider.'-account-1',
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
    private function setupFacebook(): array
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);
        $account = $this->createAccount($workspace, $owner, 'facebook');

        return [$owner, $workspace, $account];
    }

    private function postsUrl(Workspace $workspace): string
    {
        return '/api/v1/workspaces/'.$workspace->public_id.'/content/posts';
    }

    private function createPost(User $owner, Workspace $workspace, SocialAccount $account, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($owner)->postJson($this->postsUrl($workspace), array_merge([
            'text' => 'Hello Facebook!',
            'social_account_ids' => [$account->getKey()],
        ], $overrides));
    }

    /** Read one field out of a faked multipart request's data() parts. */
    private function multipartField($request, string $name): mixed
    {
        foreach ((array) $request->data() as $part) {
            if (is_array($part) && ($part['name'] ?? null) === $name) {
                return $part['contents'] ?? null;
            }
        }

        return null;
    }

    /** How many recorded HTTP requests match $match (assertSentCount takes no callback here). */
    private function countRequests(callable $match): int
    {
        return collect(Http::recorded())
            ->filter(fn ($pair) => $match($pair[0]))
            ->count();
    }

    /** Fake Graph v21.0: feed, photos, videos, permalink lookup. */
    private function fakeFacebook(): void
    {
        Http::fake(function ($request) {
            $url = strtok($request->url(), '?');
            $data = $request->data();

            // Permalink lookup: GET /v21.0/{id}?fields=permalink_url
            if ($request->method() === 'GET' && preg_match('#graph\.facebook\.com/v21\.0/[^/]+$#', $url)) {
                return Http::response(['permalink_url' => 'https://www.facebook.com/permalink/67890'], 200);
            }

            // Text post: POST /v21.0/{page-id}/feed
            if (str_ends_with($url, '/fb-page-123/feed')) {
                // The fake is registered once in setUp (Http::fake merges
                // stubs, so re-registering mid-test would not replace it);
                // tests steer the feed outcome via $this->feedError.
                if ($this->feedError !== null) {
                    return Http::response(['error' => $this->feedError], 400);
                }

                return Http::response(['id' => 'fb-page-123_67890'], 200);
            }

            // Image upload: POST /v21.0/{page-id}/photos (unpublished in
            // Module 12; each call gets a distinct fake photo id).
            if (str_ends_with($url, '/fb-page-123/photos')) {
                if ($this->photosError !== null) {
                    return Http::response(['error' => $this->photosError], 400);
                }

                return Http::response(['id' => 'fb-photo-'.(1000 + $this->photoSeq++)], 200);
            }

            // Video upload: POST /v21.0/{page-id}/videos
            if (str_ends_with($url, '/fb-page-123/videos')) {
                if ($this->videoError !== null) {
                    return Http::response(['error' => $this->videoError], 400);
                }

                return Http::response(['id' => 'fb-video-222'], 200);
            }

            return Http::response(['error' => ['message' => 'Unexpected Graph URL: '.$url, 'code' => 1]], 400);
        });
    }

    // -- creation + validation ----------------------------------------------

    public function test_create_draft_returns_201_with_post_shape_and_no_tokens(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();

        $res = $this->createPost($owner, $workspace, $account);

        $res->assertCreated();
        $res->assertJsonPath('success', true);
        $res->assertJsonPath('data.post.status', 'draft');
        $res->assertJsonPath('data.post.text', 'Hello Facebook!');
        $res->assertJsonPath('data.post.targets.0.status', 'pending');
        $res->assertJsonPath('data.post.targets.0.provider', 'facebook');

        // No token anywhere in the response body.
        $this->assertStringNotContainsString('access_token', $res->getContent());
        $this->assertStringNotContainsString('refresh_token', $res->getContent());
        $this->assertStringNotContainsString('facebook-page-token-secret', $res->getContent());
    }

    public function test_create_requires_text_or_media_and_validates_accounts(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();

        // Neither text nor media.
        $this->createPost($owner, $workspace, $account, ['text' => null])
            ->assertStatus(422);

        // Text too long.
        $this->createPost($owner, $workspace, $account, ['text' => str_repeat('x', 5001)])
            ->assertStatus(422);

        // Disconnected account.
        $account->update(['status' => 'expired']);
        $this->createPost($owner, $workspace, $account)->assertStatus(422);
    }

    public function test_cross_workspace_account_is_422_and_auth_rules_apply(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();
        [$otherOwner, $otherWorkspace] = $this->createWorkspace();
        $this->createSubscription($otherWorkspace);
        $foreign = $this->createAccount($otherWorkspace, $otherOwner, 'facebook', [
            'provider_account_id' => 'fb-page-999',
        ]);

        // Auth rules — FIRST in this test, because actingAs() persists
        // for the rest of the test method once it is called.
        $this->postJson($this->postsUrl($workspace), [
            'text' => 'x', 'social_account_ids' => [$account->getKey()],
        ])->assertUnauthorized();
        $this->actingAs($otherOwner)->postJson($this->postsUrl($workspace), [
            'text' => 'x', 'social_account_ids' => [$account->getKey()],
        ])->assertForbidden();
        $this->actingAs($owner)->postJson('/api/v1/workspaces/nope/content/posts', [
            'text' => 'x', 'social_account_ids' => [$account->getKey()],
        ])->assertNotFound();

        // Foreign account in the target list.
        $this->createPost($owner, $workspace, $account, ['social_account_ids' => [$foreign->getKey()]])
            ->assertStatus(422);

        // Cross-workspace detail is forbidden, never a leak.
        $postId = $this->createPost($owner, $workspace, $account)->json('data.post.id');
        $this->actingAs($otherOwner)->getJson($this->postsUrl($workspace).'/'.$postId)
            ->assertForbidden();
        $this->actingAs($owner)->getJson($this->postsUrl($otherWorkspace).'/'.$postId)
            ->assertForbidden();

        // Scoped lookup: a post that exists, but in another workspace,
        // is a 404 under this workspace's URL.
        $foreignPostId = $this->createPost($otherOwner, $otherWorkspace, $foreign, [
            'social_account_ids' => [$foreign->getKey()],
        ])->json('data.post.id');
        $this->actingAs($owner)->getJson($this->postsUrl($workspace).'/'.$foreignPostId)
            ->assertNotFound();
    }

    public function test_list_is_paginated_newest_first_and_detail_has_no_tokens(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();

        $first = $this->createPost($owner, $workspace, $account, ['text' => 'First'])->json('data.post.id');
        $second = $this->createPost($owner, $workspace, $account, ['text' => 'Second'])->json('data.post.id');

        $res = $this->actingAs($owner)->getJson($this->postsUrl($workspace));
        $res->assertOk();
        $res->assertJsonPath('data.posts.total', 2);
        $res->assertJsonPath('data.posts.per_page', 15);
        $res->assertJsonPath('data.posts.data.0.id', $second);
        $res->assertJsonPath('data.posts.data.1.id', $first);

        $detail = $this->actingAs($owner)->getJson($this->postsUrl($workspace).'/'.$second);
        $detail->assertOk();
        $detail->assertJsonPath('data.post.text', 'Second');
        $this->assertStringNotContainsString('access_token', $detail->getContent());
        $this->assertStringNotContainsString('facebook-page-token-secret', $detail->getContent());
    }

    public function test_scheduled_at_with_offset_stored_as_utc_and_bare_time_uses_workspace_timezone(): void
    {
        [$owner, $workspace] = $this->createWorkspace('Asia/Dhaka');
        $this->createSubscription($workspace);
        $account = $this->createAccount($workspace, $owner, 'facebook');

        // With offset: 12:00 +06:00 == 06:00 UTC.
        $res = $this->createPost($owner, $workspace, $account, [
            'scheduled_at' => now()->addDay()->setTime(12, 0)->toIso8601String(),
        ]);
        $res->assertCreated();
        $res->assertJsonPath('data.post.status', 'scheduled');
        $post = Post::findOrFail($res->json('data.post.id'));
        $this->assertSame('UTC', $post->scheduled_at->timezoneName);

        // Bare timestamp: read in Asia/Dhaka (UTC+6), so 12:00 Dhaka == 06:00 UTC.
        $bare = now()->addDays(2)->setTime(12, 0)->format('Y-m-d\TH:i:s');
        $res2 = $this->createPost($owner, $workspace, $account, ['scheduled_at' => $bare]);
        $res2->assertCreated();
        $post2 = Post::findOrFail($res2->json('data.post.id'));
        $this->assertSame(6, (int) $post2->scheduled_at->format('H'));

        // Past scheduled_at is rejected.
        $this->createPost($owner, $workspace, $account, [
            'scheduled_at' => now()->subHour()->toIso8601String(),
        ])->assertStatus(422);
    }

    // -- Facebook publishing -------------------------------------------------

    public function test_facebook_text_post_calls_feed_with_message_and_page_token(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();

        $postId = $this->createPost($owner, $workspace, $account)->json('data.post.id');

        $res = $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$postId.'/publish-now');
        $res->assertOk();
        $res->assertJsonPath('data.post.status', 'published');

        Http::assertSent(function ($request) {
            return str_ends_with(strtok($request->url(), '?'), '/fb-page-123/feed')
                && $request->method() === 'POST'
                && ($request->data()['message'] ?? null) === 'Hello Facebook!'
                && ($request->data()['access_token'] ?? null) === 'facebook-page-token-secret';
        });
        Http::assertSent(function ($request) {
            // Permalink lookup after the feed post.
            return $request->method() === 'GET'
                && str_contains($request->url(), 'fb-page-123_67890')
                && ($request->data()['fields'] ?? null) === 'permalink_url';
        });

        $target = PostTarget::query()->where('post_id', $postId)->firstOrFail();
        $this->assertSame('published', $target->status);
        $this->assertSame('fb-page-123_67890', $target->provider_post_id);
        $this->assertSame('https://www.facebook.com/permalink/67890', $target->provider_post_url);
    }

    /**
     * Module 12: a single image now goes through the multi-photo flow —
     * one unpublished upload, then one feed post carrying it via
     * attached_media. The returned id is the FEED post id, not a
     * photo id (the old published=true photo post is gone).
     */
    public function test_facebook_image_post_uploads_unpublished_then_feed_with_attached_media(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();
        Storage::fake('public');

        $upload = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/'.$workspace->public_id.'/content/media',
            ['file' => UploadedFile::fake()->image('cat.jpg')],
        );
        $upload->assertCreated();
        $path = $upload->json('data.path');
        Storage::disk('public')->assertExists($path);

        $postId = $this->createPost($owner, $workspace, $account, ['media' => [$path]])->json('data.post.id');

        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$postId.'/publish-now')->assertOk();

        // One unpublished photo upload (no caption — the message lives
        // on the feed post).
        Http::assertSent(function ($request) {
            return str_ends_with(strtok($request->url(), '?'), '/fb-page-123/photos')
                && $request->method() === 'POST'
                && $this->multipartField($request, 'published') === 'false'
                && $this->multipartField($request, 'access_token') === 'facebook-page-token-secret'
                && $this->multipartField($request, 'source') !== null;
        });
        $this->assertSame(1, $this->countRequests(
            fn ($request) => str_ends_with(strtok($request->url(), '?'), '/fb-page-123/photos')
        ));

        // One feed post carrying the photo via attached_media (JSON).
        Http::assertSent(function ($request) {
            return str_ends_with(strtok($request->url(), '?'), '/fb-page-123/feed')
                && $request->method() === 'POST'
                && ($request->data()['message'] ?? null) === 'Hello Facebook!'
                && ($request->data()['attached_media'] ?? null) === '[{"media_fbid":"fb-photo-1000"}]'
                && ($request->data()['access_token'] ?? null) === 'facebook-page-token-secret';
        });

        $target = PostTarget::query()->where('post_id', $postId)->firstOrFail();
        $this->assertSame('published', $target->status);
        $this->assertSame('fb-page-123_67890', $target->provider_post_id);
        $this->assertSame('https://www.facebook.com/permalink/67890', $target->provider_post_url);
        $this->assertNull(Post::findOrFail($postId)->publish_note);
    }

    public function test_facebook_multi_photo_post_uploads_each_image_then_one_feed_post(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();
        Storage::fake('public');

        $paths = [];
        foreach (['one.jpg', 'two.jpg', 'three.jpg'] as $name) {
            $upload = $this->actingAs($owner)->postJson(
                '/api/v1/workspaces/'.$workspace->public_id.'/content/media',
                ['file' => UploadedFile::fake()->image($name)],
            );
            $upload->assertCreated();
            $paths[] = $upload->json('data.path');
        }

        $postId = $this->createPost($owner, $workspace, $account, ['media' => $paths])->json('data.post.id');

        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$postId.'/publish-now')->assertOk();

        // Three unpublished uploads, one per image.
        $this->assertSame(3, $this->countRequests(
            fn ($request) => str_ends_with(strtok($request->url(), '?'), '/fb-page-123/photos')
                && $request->method() === 'POST'
                && $this->multipartField($request, 'published') === 'false'
        ));

        // Exactly one feed post, carrying all three photo ids.
        $this->assertSame(1, $this->countRequests(
            fn ($request) => str_ends_with(strtok($request->url(), '?'), '/fb-page-123/feed')
        ));
        Http::assertSent(function ($request) {
            return str_ends_with(strtok($request->url(), '?'), '/fb-page-123/feed')
                && ($request->data()['attached_media'] ?? null)
                    === '[{"media_fbid":"fb-photo-1000"},{"media_fbid":"fb-photo-1001"},{"media_fbid":"fb-photo-1002"}]';
        });

        $target = PostTarget::query()->where('post_id', $postId)->firstOrFail();
        $this->assertSame('published', $target->status);
        $this->assertSame('fb-page-123_67890', $target->provider_post_id);
    }

    public function test_facebook_video_post_calls_videos_with_description_and_title(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();
        Storage::fake('public');

        $longText = str_repeat('Video caption. ', 10); // 150 chars — title is the first 100.
        $upload = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/'.$workspace->public_id.'/content/media',
            ['file' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4')],
        );
        $upload->assertCreated();
        $upload->assertJsonPath('data.kind', 'video');

        $postId = $this->createPost($owner, $workspace, $account, [
            'text' => $longText,
            'media' => [$upload->json('data.path')],
        ])->json('data.post.id');

        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$postId.'/publish-now')->assertOk();

        Http::assertSent(function ($request) use ($longText) {
            return str_ends_with(strtok($request->url(), '?'), '/fb-page-123/videos')
                && $request->method() === 'POST'
                // Laravel trims request input, so the stored text (and
                // the sent description) is the trimmed caption.
                && $this->multipartField($request, 'description') === trim($longText)
                && $this->multipartField($request, 'title') === mb_substr($longText, 0, 100)
                && $this->multipartField($request, 'access_token') === 'facebook-page-token-secret'
                && $this->multipartField($request, 'source') !== null;
        });
        // No photo upload, no feed post for a video.
        $this->assertSame(0, $this->countRequests(
            fn ($request) => str_ends_with(strtok($request->url(), '?'), '/fb-page-123/photos')
        ));

        $target = PostTarget::query()->where('post_id', $postId)->firstOrFail();
        $this->assertSame('published', $target->status);
        $this->assertSame('fb-video-222', $target->provider_post_id);
        $this->assertSame('https://www.facebook.com/permalink/67890', $target->provider_post_url);
    }

    public function test_facebook_video_post_without_text_uses_default_title(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();
        Storage::fake('public');

        $upload = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/'.$workspace->public_id.'/content/media',
            ['file' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4')],
        );
        $upload->assertCreated();

        $postId = $this->createPost($owner, $workspace, $account, [
            'text' => null,
            'media' => [$upload->json('data.path')],
        ])->json('data.post.id');

        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$postId.'/publish-now')->assertOk();

        Http::assertSent(function ($request) {
            return str_ends_with(strtok($request->url(), '?'), '/fb-page-123/videos')
                && $this->multipartField($request, 'title') === 'Socirova post';
        });
        $this->assertSame('published', PostTarget::query()->where('post_id', $postId)->firstOrFail()->status);
    }

    /**
     * Provider-level priority: a post holding BOTH a video and an
     * image entry (impossible via the API — PostService rejects the
     * mix — but possible in stored data) publishes via /videos and
     * never touches /photos.
     */
    public function test_video_takes_priority_over_photos_when_both_present(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();
        Storage::fake('public');
        Storage::disk('public')->put('social-media/'.$workspace->public_id.'/clip.mp4', 'fake-video');
        Storage::disk('public')->put('social-media/'.$workspace->public_id.'/pic.jpg', 'fake-image');

        $post = Post::create([
            'workspace_id' => $workspace->getKey(),
            'author_id' => $owner->getKey(),
            'text' => 'Both kinds',
            'status' => Post::STATUS_DRAFT,
            'media' => [
                ['path' => 'social-media/'.$workspace->public_id.'/pic.jpg', 'kind' => 'image', 'url' => '/storage/x/pic.jpg'],
                ['path' => 'social-media/'.$workspace->public_id.'/clip.mp4', 'kind' => 'video', 'url' => '/storage/x/clip.mp4'],
            ],
        ]);
        PostTarget::create([
            'post_id' => $post->getKey(),
            'social_account_id' => $account->getKey(),
            'status' => PostTarget::STATUS_PENDING,
        ]);

        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$post->getKey().'/publish-now')->assertOk();

        $this->assertSame(1, $this->countRequests(
            fn ($request) => str_ends_with(strtok($request->url(), '?'), '/fb-page-123/videos')
        ));
        $this->assertSame(0, $this->countRequests(
            fn ($request) => str_ends_with(strtok($request->url(), '?'), '/fb-page-123/photos')
        ));
        $this->assertSame('published', PostTarget::query()->where('post_id', $post->getKey())->firstOrFail()->status);
    }

    public function test_token_expired_on_videos_and_photos_endpoints_maps_to_exact_wording(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();
        Storage::fake('public');

        $expired = [
            'message' => 'Error validating access token: Session has expired.',
            'type' => 'OAuthException', 'code' => 190,
        ];

        // Expired token on the videos endpoint.
        $this->videoError = $expired;
        $videoUpload = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/'.$workspace->public_id.'/content/media',
            ['file' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4')],
        );
        $videoPostId = $this->createPost($owner, $workspace, $account, [
            'media' => [$videoUpload->json('data.path')],
        ])->json('data.post.id');
        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$videoPostId.'/publish-now')->assertOk();

        $videoTarget = PostTarget::query()->where('post_id', $videoPostId)->firstOrFail();
        $this->assertSame('failed', $videoTarget->status);
        $this->assertSame('Token expired — reconnect your account', $videoTarget->error);
        $this->assertSame('expired', $account->fresh()->status);

        // Expired token on the photos endpoint (account re-connected first).
        // fresh() first: this instance still thinks the status is
        // 'connected' (the job expired it via another instance), so a
        // plain update() would see no change and skip the query.
        $account->fresh()->update(['status' => 'connected']);
        $this->videoError = null;
        $this->photosError = $expired;
        $imageUpload = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/'.$workspace->public_id.'/content/media',
            ['file' => UploadedFile::fake()->image('pic.jpg')],
        );
        $photoPostId = $this->createPost($owner, $workspace, $account, [
            'media' => [$imageUpload->json('data.path')],
        ])->json('data.post.id');
        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$photoPostId.'/publish-now')->assertOk();

        $photoTarget = PostTarget::query()->where('post_id', $photoPostId)->firstOrFail();
        $this->assertSame('failed', $photoTarget->status);
        $this->assertSame('Token expired — reconnect your account', $photoTarget->error);
        $this->assertSame('expired', $account->fresh()->status);
    }

    public function test_graph_error_fails_target_with_short_error_and_expired_token_message(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();

        // Generic Graph error.
        $this->feedError = [
            'message' => 'The post could not be published because of a policy violation.',
            'type' => 'OAuthException', 'code' => 368,
        ];

        $postId = $this->createPost($owner, $workspace, $account)->json('data.post.id');
        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$postId.'/publish-now')->assertOk();

        $target = PostTarget::query()->where('post_id', $postId)->firstOrFail();
        $this->assertSame('failed', $target->status);
        $this->assertSame('The post could not be published because of a policy violation.', $target->error);
        $this->assertSame('failed', Post::findOrFail($postId)->status);

        // Expired token (code 190) → exact wording, account marked expired.
        $this->feedError = [
            'message' => 'Error validating access token: Session has expired.',
            'type' => 'OAuthException', 'code' => 190,
        ];

        $postId2 = $this->createPost($owner, $workspace, $account)->json('data.post.id');
        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$postId2.'/publish-now')->assertOk();

        $target2 = PostTarget::query()->where('post_id', $postId2)->firstOrFail();
        $this->assertSame('failed', $target2->status);
        $this->assertSame('Token expired — reconnect your account', $target2->error);
        $this->assertSame('expired', $account->fresh()->status);
    }

    public function test_unsupported_provider_fails_with_not_supported(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);
        $account = $this->createAccount($workspace, $owner, 'linkedin');

        // Unsupported providers are blocked at creation time
        // (Completion Pack 1): the post is never created, so there is
        // no target to fail at publish time.
        $res = $this->createPost($owner, $workspace, $account);
        $res->assertStatus(422);
        $this->assertStringContainsString('not available', json_encode($res->json('errors')));
        $this->assertSame(0, Post::query()->count());
    }

    public function test_test_provider_publishes_end_to_end_with_fake_url(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);
        $account = $this->createAccount($workspace, $owner, 'test');

        $postId = $this->createPost($owner, $workspace, $account)->json('data.post.id');
        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$postId.'/publish-now')->assertOk();

        $target = PostTarget::query()->where('post_id', $postId)->firstOrFail();
        $this->assertSame('published', $target->status);
        $this->assertStringStartsWith('test-', (string) $target->provider_post_id);
        $this->assertStringStartsWith('https://example.test/posts/', (string) $target->provider_post_url);
        $this->assertSame('published', Post::findOrFail($postId)->status);
    }

    // -- scheduling, dedup, retry, cancel, delete ----------------------------

    public function test_publish_due_publishes_only_due_posts_and_never_twice(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();

        $dueId = $this->createPost($owner, $workspace, $account, [
            'scheduled_at' => now()->addHour()->toIso8601String(),
        ])->json('data.post.id');
        $earlyId = $this->createPost($owner, $workspace, $account, [
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
        ])->json('data.post.id');

        // Make the first one due by moving its time into the past.
        Post::findOrFail($dueId)->update(['scheduled_at' => now()->subMinute()]);

        $this->artisan('posts:publish-due')->assertExitCode(0);
        $this->assertSame('published', Post::findOrFail($dueId)->status);
        $this->assertSame('scheduled', Post::findOrFail($earlyId)->status);

        // A second run must not publish the due post's target again.
        $this->artisan('posts:publish-due')->assertExitCode(0);
        $this->assertSame(1, $this->countRequests(
            fn ($request) => str_ends_with(strtok($request->url(), '?'), '/fb-page-123/feed')
        ));
        $this->assertSame(1, PostTarget::query()->where('post_id', $dueId)->count());
    }

    public function test_retry_reruns_failed_targets_only_and_never_republishes(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);
        $fb = $this->createAccount($workspace, $owner, 'facebook');
        $test = $this->createAccount($workspace, $owner, 'test');

        // First run: Facebook fails, test succeeds.
        $this->feedError = [
            'message' => 'Temporary Facebook failure.', 'type' => 'OAuthException', 'code' => 2,
        ];

        $postId = $this->createPost($owner, $workspace, $fb, [
            'social_account_ids' => [$fb->getKey(), $test->getKey()],
        ])->json('data.post.id');
        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$postId.'/publish-now')->assertOk();

        $this->assertSame('partial', Post::findOrFail($postId)->status);
        $fbTarget = PostTarget::query()->where('post_id', $postId)->where('social_account_id', $fb->getKey())->firstOrFail();
        $testTarget = PostTarget::query()->where('post_id', $postId)->where('social_account_id', $test->getKey())->firstOrFail();
        $this->assertSame('failed', $fbTarget->status);
        $this->assertSame('published', $testTarget->status);
        $publishedTestId = $testTarget->provider_post_id;

        // Retry with Facebook healthy again: only the Facebook target is attempted.
        $this->feedError = null;
        $res = $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$postId.'/retry');
        $res->assertOk();
        $res->assertJsonPath('data.post.status', 'published');

        $this->assertSame('published', $fbTarget->fresh()->status);
        $this->assertSame($publishedTestId, $testTarget->fresh()->provider_post_id);
        $this->assertSame('published', $testTarget->fresh()->status);
        // Two feed attempts total: the failed first attempt + the retry.
        // The test target was published once and never re-attempted
        // (its provider_post_id is unchanged above).
        $this->assertSame(2, $this->countRequests(
            fn ($request) => str_ends_with(strtok($request->url(), '?'), '/fb-page-123/feed')
        ));
    }

    public function test_schedule_cancel_and_delete_rules(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();

        $draftId = $this->createPost($owner, $workspace, $account)->json('data.post.id');

        // Schedule the draft.
        $res = $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$draftId.'/schedule', [
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ]);
        $res->assertOk();
        $res->assertJsonPath('data.post.status', 'scheduled');

        // Schedule with a past time is rejected.
        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$draftId.'/schedule', [
            'scheduled_at' => now()->subHour()->toIso8601String(),
        ])->assertStatus(422);

        // Cancel returns it to draft.
        $res = $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$draftId.'/cancel');
        $res->assertOk();
        $res->assertJsonPath('data.post.status', 'draft');

        // Cancelling a draft is a 422.
        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$draftId.'/cancel')
            ->assertStatus(422);

        // Delete a draft works; delete a published post does not.
        $this->actingAs($owner)->deleteJson($this->postsUrl($workspace).'/'.$draftId)->assertOk();
        $this->assertNull(Post::find($draftId));

        $publishedId = $this->createPost($owner, $workspace, $account)->json('data.post.id');
        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$publishedId.'/publish-now')->assertOk();
        $this->actingAs($owner)->deleteJson($this->postsUrl($workspace).'/'.$publishedId)
            ->assertStatus(422);
    }

    // -- entitlements ---------------------------------------------------------

    public function test_scheduled_posts_entitlement_blocks_over_limit_and_without_subscription(): void
    {
        // Limit of 1: first scheduled post ok, second 422. Drafts do
        // NOT consume the quota (Completion Pack 1 counts posts in
        // their intended scheduled month), so the quota is exercised
        // with scheduled_at set.
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, scheduledLimit: 1);
        $account = $this->createAccount($workspace, $owner, 'facebook');
        $scheduledAt = now()->addDay()->toIso8601String();
        $this->createPost($owner, $workspace, $account, ['scheduled_at' => $scheduledAt])->assertCreated();
        $this->createPost($owner, $workspace, $account, ['scheduled_at' => $scheduledAt])->assertStatus(422);

        // No subscription at all → 422 with the subscription message
        // (in the errors payload — the top-level message is generic).
        [$owner2, $workspace2] = $this->createWorkspace();
        $account2 = $this->createAccount($workspace2, $owner2, 'facebook');
        $res = $this->createPost($owner2, $workspace2, $account2);
        $res->assertStatus(422);
        $this->assertStringContainsString('active subscription or trial', json_encode($res->json('errors')));
    }

    // -- media upload ----------------------------------------------------------

    public function test_media_upload_validation_and_shape(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        Storage::fake('public');

        $url = '/api/v1/workspaces/'.$workspace->public_id.'/content/media';

        $res = $this->actingAs($owner)->postJson($url, [
            'file' => UploadedFile::fake()->image('photo.png'),
        ]);
        $res->assertCreated();
        $res->assertJsonPath('data.kind', 'image');
        $this->assertStringStartsWith('social-media/'.$workspace->public_id.'/', $res->json('data.path'));
        $this->assertStringContainsString('/storage/social-media/', $res->json('data.url'));
        Storage::disk('public')->assertExists($res->json('data.path'));

        // Wrong type.
        $this->actingAs($owner)->postJson($url, [
            'file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ])->assertStatus(422);

        // Too large (11 MB).
        $this->actingAs($owner)->postJson($url, [
            'file' => UploadedFile::fake()->image('big.jpg')->size(11 * 1024),
        ])->assertStatus(422);

        // Missing file.
        $this->actingAs($owner)->postJson($url, [])->assertStatus(422);

        // Non-owner is 403.
        [$otherOwner] = $this->createWorkspace();
        $this->actingAs($otherOwner)->postJson($url, [
            'file' => UploadedFile::fake()->image('photo.png'),
        ])->assertForbidden();
    }

        /**
     * Module 12: video upload + post media rules (at most 10 images,
     * at most one video, a video is the only media item).
     */
    public function test_media_upload_video_accepted_and_post_media_rules_enforced(): void
    {
        [$owner, $workspace, $account] = $this->setupFacebook();
        Storage::fake('public');

        $url = '/api/v1/workspaces/'.$workspace->public_id.'/content/media';

        // Single video accepted, kind video.
        $video = $this->actingAs($owner)->postJson($url, [
            'file' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4'),
        ]);
        $video->assertCreated();
        $video->assertJsonPath('data.kind', 'video');
        $videoPath = $video->json('data.path');
        Storage::disk('public')->assertExists($videoPath);

        // mov and webm are accepted too.
        $this->actingAs($owner)->postJson($url, [
            'file' => UploadedFile::fake()->create('clip.mov', 100, 'video/quicktime'),
        ])->assertCreated()->assertJsonPath('data.kind', 'video');
        $this->actingAs($owner)->postJson($url, [
            'file' => UploadedFile::fake()->create('clip.webm', 100, 'video/webm'),
        ])->assertCreated()->assertJsonPath('data.kind', 'video');

        // Wrong video mime (avi) rejected.
        $this->actingAs($owner)->postJson($url, [
            'file' => UploadedFile::fake()->create('clip.avi', 100, 'video/x-msvideo'),
        ])->assertStatus(422);

        // Video over 250 MB (256001 KB) rejected.
        $this->actingAs($owner)->postJson($url, [
            'file' => UploadedFile::fake()->create('big.mp4', 256001, 'video/mp4'),
        ])->assertStatus(422);

        // An image is still capped at 10 MB.
        $this->actingAs($owner)->postJson($url, [
            'file' => UploadedFile::fake()->image('big.jpg')->size(11 * 1024),
        ])->assertStatus(422);

        // Single video post: accepted, stored kind is video.
        $res = $this->createPost($owner, $workspace, $account, ['media' => [$videoPath]]);
        $res->assertCreated();
        $res->assertJsonPath('data.post.media.0.kind', 'video');

        // Video + image mixed: 422 with the exact message.
        $image = $this->actingAs($owner)->postJson($url, [
            'file' => UploadedFile::fake()->image('pic.jpg'),
        ]);
        $imagePath = $image->json('data.path');
        $mixed = $this->createPost($owner, $workspace, $account, ['media' => [$videoPath, $imagePath]]);
        $mixed->assertStatus(422);
        $this->assertStringContainsString(
            'A post can have a video or photos, not both',
            json_encode($mixed->json('errors'))
        );

        // Two videos: 422.
        $video2 = $this->actingAs($owner)->postJson($url, [
            'file' => UploadedFile::fake()->create('clip2.mp4', 100, 'video/mp4'),
        ]);
        $this->createPost($owner, $workspace, $account, [
            'media' => [$videoPath, $video2->json('data.path')],
        ])->assertStatus(422);

        // 10 images: accepted.
        $paths = [];
        for ($i = 0; $i < 10; $i++) {
            $paths[] = $this->actingAs($owner)->postJson($url, [
                'file' => UploadedFile::fake()->image("img{$i}.jpg"),
            ])->json('data.path');
        }
        $this->createPost($owner, $workspace, $account, ['media' => $paths])->assertCreated();

        // 11 images: rejected (controller media max:10).
        $paths[] = $imagePath;
        $this->createPost($owner, $workspace, $account, ['media' => $paths])->assertStatus(422);
    }

    public function test_test_provider_video_post_gets_fake_videos_url(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);
        $account = $this->createAccount($workspace, $owner, 'test');
        Storage::fake('public');

        $upload = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/'.$workspace->public_id.'/content/media',
            ['file' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4')],
        );
        $upload->assertCreated();

        $postId = $this->createPost($owner, $workspace, $account, [
            'media' => [$upload->json('data.path')],
        ])->json('data.post.id');
        $this->actingAs($owner)->postJson($this->postsUrl($workspace).'/'.$postId.'/publish-now')->assertOk();

        $target = PostTarget::query()->where('post_id', $postId)->firstOrFail();
        $this->assertSame('published', $target->status);
        $this->assertStringStartsWith('https://example.test/videos/', (string) $target->provider_post_url);
    }
}
