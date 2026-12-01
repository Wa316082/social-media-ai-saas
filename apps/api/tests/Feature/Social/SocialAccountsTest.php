<?php

namespace Tests\Feature\Social;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Enums\BillingInterval;
use App\Enums\PlanFeature;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\PlanPrice;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Module 9 (docs Phase 7.1): social OAuth connections.
 *
 * All provider HTTP is faked — no real OAuth call is ever made here.
 * The fake below answers per-URL so each provider's real endpoints are
 * exercised with their real request shapes.
 */
class SocialAccountsTest extends TestCase
{
    use RefreshDatabase;

    /** Pages returned by the faked Facebook /me/accounts call. */
    private array $facebookPages = [];

    /** When true, the faked token endpoints answer 400 (refresh failure). */
    private bool $failTokenCalls = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->facebookPages = [];
        config()->set('social.test_provider', false);
        $this->fakeProviders();
    }

    protected function tearDown(): void
    {
        app()->detectEnvironment(fn () => 'testing');
        parent::tearDown();
    }

    // -- helpers ------------------------------------------------------------

    /** @return array{User, Workspace} */
    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $id = DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'Social Workspace',
            'slug' => 'social-' . strtolower(Str::random(9)),
            'timezone' => 'UTC',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, Workspace::query()->findOrFail($id)];
    }

    /** Active subscription whose social_accounts.max entitlement is $limit (null = unlimited). */
    private function createSubscription(Workspace $workspace, ?int $limit): WorkspaceSubscription
    {
        $plan = app(PlanCatalogService::class)->createDraft(CreatePlanData::fromArray([
            'code' => 'social_' . strtolower(Str::random(6)),
            'name' => 'Social Plan',
        ]));
        $price = app(PlanPriceCatalogService::class)->replaceActive($plan, CreatePlanPriceData::fromArray([
            'currency' => 'BDT', 'billing_interval' => 'monthly', 'amount_minor' => 4900,
        ]));
        app(PlanEntitlementService::class)->updateDraft($plan, [
            ['feature_key' => 'social_accounts.max', 'is_enabled' => true, 'limit_value' => $limit],
            ['feature_key' => 'scheduled_posts.monthly', 'is_enabled' => true, 'limit_value' => 300],
        ]);
        app(PlanLifecycleService::class)->publish($plan);
        /** @var PlanPrice $price */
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
        $subscription->entitlements()->create([
            'feature_key' => PlanFeature::SocialAccounts,
            'is_enabled' => true,
            'limit_value' => $limit,
        ]);

        return $subscription;
    }

    private function createAccount(Workspace $workspace, User $owner, string $provider, array $overrides = []): SocialAccount
    {
        return SocialAccount::create(array_merge([
            'workspace_id' => $workspace->getKey(),
            'provider' => $provider,
            'provider_account_id' => $provider . '-account-1',
            'name' => ucfirst($provider) . ' Account',
            'username' => $provider . '-handle',
            'avatar_url' => null,
            'scopes' => ['test.read'],
            'status' => 'connected',
            'access_token' => $provider . '-access-token',
            'refresh_token' => $provider . '-refresh-token',
            'token_type' => 'Bearer',
            'expires_at' => now()->addDays(2),
            'metadata' => null,
            'last_refreshed_at' => now(),
            'last_error' => null,
            'is_test' => false,
            'connected_by' => $owner->getKey(),
        ], $overrides));
    }

    private function configure(string $provider, string $id = 'client-id', string $secret = 'client-secret'): void
    {
        config()->set('social.providers.' . $provider . '.client_id', $id);
        config()->set('social.providers.' . $provider . '.client_secret', $secret);
    }

    private function connectUrl(User $owner, Workspace $workspace, string $provider): string
    {
        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/' . $provider . '/connect'
        );
        $res->assertOk();

        return (string) $res->json('authorization_url');
    }

    private function stateFromUrl(string $authorizationUrl): string
    {
        parse_str((string) parse_url($authorizationUrl, PHP_URL_QUERY), $query);

        return (string) ($query['state'] ?? '');
    }

    private function hitCallback(string $provider, string $state, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->get('/api/v1/social-accounts/callback/' . $provider . '?' . http_build_query(
            array_merge(['state' => $state, 'code' => 'auth-code-123'], $extra)
        ));
    }

    private function location(\Illuminate\Testing\TestResponse $response): string
    {
        return (string) $response->headers->get('Location');
    }

    /** One Http::fake closure answering every provider URL used below. */
    private function fakeProviders(): void
    {
        Http::fake(function ($request) {
            // url() includes the query string — strip it for matching.
            $url = strtok($request->url(), '?');
            $data = $request->data();

            // Facebook token endpoint: code exchange vs long-lived exchange.
            if (str_contains($url, 'graph.facebook.com/v21.0/oauth/access_token')) {
                if (($data['grant_type'] ?? null) === 'fb_exchange_token') {
                    return Http::response([
                        'access_token' => 'fb-long-lived-token',
                        'token_type' => 'bearer',
                        'expires_in' => 5184000,
                    ], 200);
                }

                return Http::response([
                    'access_token' => 'fb-short-lived-token',
                    'token_type' => 'bearer',
                    'expires_in' => 3600,
                ], 200);
            }

            if (str_contains($url, 'graph.facebook.com/v21.0/me/accounts')) {
                return Http::response(['data' => $this->facebookPages], 200);
            }

            if (str_contains($url, 'graph.facebook.com/v21.0/me/permissions')) {
                return Http::response([], 200);
            }

            // Facebook /me and Instagram business account profile.
            if (str_contains($url, 'graph.facebook.com/v21.0/me')) {
                return Http::response([
                    'id' => 'fb-user-1',
                    'name' => 'FB User',
                    'picture' => ['data' => ['url' => 'https://example.test/fb.jpg']],
                ], 200);
            }

            if (preg_match('#graph\.facebook\.com/v21\.0/ig-[a-z0-9-]+$#', $url)) {
                return Http::response([
                    'id' => 'ig-business-1',
                    'username' => 'ig-business',
                    'profile_picture_url' => 'https://example.test/ig.jpg',
                ], 200);
            }

            if (str_contains($url, 'linkedin.com/oauth/v2/accessToken')) {
                return Http::response([
                    'access_token' => 'li-access-token',
                    'refresh_token' => 'li-refresh-token',
                    'token_type' => 'Bearer',
                    'expires_in' => 5184000,
                ], 200);
            }

            if (str_contains($url, 'api.linkedin.com/v2/userinfo')) {
                return Http::response([
                    'sub' => 'li-user-1',
                    'name' => 'LinkedIn User',
                    'given_name' => 'LinkedIn',
                    'family_name' => 'User',
                    'email' => 'li@example.test',
                    'picture' => 'https://example.test/li.jpg',
                ], 200);
            }

            if (str_contains($url, 'api.twitter.com/2/oauth2/token')) {
                if ($this->failTokenCalls) {
                    return Http::response(['error' => 'invalid_grant', 'error_description' => 'Refresh token expired.'], 400);
                }

                if (($data['grant_type'] ?? null) === 'refresh_token') {
                    return Http::response([
                        'access_token' => 'x-access-token-refreshed',
                        'refresh_token' => 'x-refresh-token-new',
                        'token_type' => 'bearer',
                        'expires_in' => 7200,
                    ], 200);
                }

                return Http::response([
                    'access_token' => 'x-access-token',
                    'refresh_token' => 'x-refresh-token',
                    'token_type' => 'bearer',
                    'expires_in' => 7200,
                ], 200);
            }

            if (str_contains($url, 'api.twitter.com/2/users/me')) {
                return Http::response(['data' => [
                    'id' => 'x-user-1',
                    'name' => 'X User',
                    'username' => 'xuser',
                    'profile_image_url' => 'https://example.test/x.jpg',
                ]], 200);
            }

            if (str_contains($url, 'api.pinterest.com/v5/oauth/token')) {
                return Http::response([
                    'access_token' => 'pin-access-token',
                    'refresh_token' => 'pin-refresh-token',
                    'token_type' => 'Bearer',
                    'expires_in' => 3600,
                ], 200);
            }

            if (str_contains($url, 'api.pinterest.com/v5/user_account')) {
                return Http::response([
                    'username' => 'pinuser',
                    'profile_image' => 'https://example.test/pin.jpg',
                ], 200);
            }

            if (str_contains($url, 'open.tiktokapis.com/v2/oauth/token')) {
                return Http::response([
                    'access_token' => 'tt-access-token',
                    'refresh_token' => 'tt-refresh-token',
                    'token_type' => 'Bearer',
                    'expires_in' => 86400,
                ], 200);
            }

            if (str_contains($url, 'open.tiktokapis.com/v2/user/info')) {
                return Http::response(['data' => ['user' => [
                    'open_id' => 'tt-open-id-1',
                    'display_name' => 'TikTok User',
                    'avatar_url' => 'https://example.test/tt.jpg',
                ]]], 200);
            }

            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response([
                    'access_token' => 'yt-access-token',
                    'refresh_token' => 'yt-refresh-token',
                    'token_type' => 'Bearer',
                    'expires_in' => 3600,
                ], 200);
            }

            if (str_contains($url, 'googleapis.com/youtube/v3/channels')) {
                return Http::response(['items' => [[
                    'id' => 'yt-channel-1',
                    'snippet' => [
                        'title' => 'YT Channel',
                        'customUrl' => '@ytchannel',
                        'description' => 'A channel',
                        'thumbnails' => ['default' => ['url' => 'https://example.test/yt.jpg']],
                    ],
                ]]], 200);
            }

            // Anything unexpected fails loudly instead of silently passing.
            return Http::response(['error' => 'unexpected provider call: ' . $url], 404);
        });
    }

    private function twoPages(): array
    {
        return [
            [
                'id' => 'page-1',
                'name' => 'First Page',
                'category' => 'Brand',
                'access_token' => 'page-token-1',
                'instagram_business_account' => ['id' => 'ig-business-1'],
            ],
            [
                'id' => 'page-2',
                'name' => 'Second Page',
                'category' => 'Community',
                'access_token' => 'page-token-2',
            ],
        ];
    }

    // -- list ---------------------------------------------------------------

    public function test_list_returns_seven_providers_in_order_with_limit_and_no_tokens(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);

        $res = $this->actingAs($owner)->getJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts'
        );

        $res->assertOk()
            ->assertJsonPath('limit.allowed', true)
            ->assertJsonPath('limit.limit', 5)
            ->assertJsonPath('limit.connected_count', 0)
            ->assertJsonCount(7, 'providers');
        $this->assertSame(
            ['facebook', 'instagram', 'linkedin', 'x', 'pinterest', 'tiktok', 'youtube'],
            array_column($res->json('providers'), 'provider')
        );
        $this->assertSame('Facebook', $res->json('providers.0.label'));
        $this->assertFalse($res->json('providers.0.configured'));

        // No token material anywhere in the response.
        $this->assertStringNotContainsString('access_token', $res->getContent());
        $this->assertStringNotContainsString('refresh_token', $res->getContent());
    }

    public function test_list_denied_without_subscription_reports_no_limit(): void
    {
        [$owner, $workspace] = $this->createWorkspace();

        $res = $this->actingAs($owner)->getJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts'
        );

        $res->assertOk()
            ->assertJsonPath('limit.allowed', false)
            ->assertJsonPath('limit.limit', null)
            ->assertJsonPath('limit.connected_count', 0);
    }

    public function test_list_unlimited_plan_reports_null_limit(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, null);

        $res = $this->actingAs($owner)->getJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts'
        );

        $res->assertOk()
            ->assertJsonPath('limit.allowed', true)
            ->assertJsonPath('limit.limit', null);
    }

    public function test_unauthenticated_list_is_401_non_owner_is_403_unknown_workspace_is_404(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $stranger = User::factory()->create();

        $this->getJson('/api/v1/workspaces/' . $workspace->public_id . '/social-accounts')
            ->assertUnauthorized();
        $this->actingAs($stranger)->getJson('/api/v1/workspaces/' . $workspace->public_id . '/social-accounts')
            ->assertForbidden();
        $this->actingAs($owner)->getJson('/api/v1/workspaces/' . (string) Str::ulid() . '/social-accounts')
            ->assertNotFound();
    }

    // -- connect ------------------------------------------------------------

    public function test_connect_unconfigured_provider_returns_422_and_never_redirects(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);

        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/facebook/connect'
        );

        $res->assertUnprocessable();
        $this->assertStringContainsString('not configured', (string) $res->json('errors.provider.0'));
    }

    public function test_connect_unknown_provider_returns_404(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);

        $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/myspace/connect'
        )->assertNotFound();
    }

    public function test_connect_denied_without_subscription_returns_422(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->configure('linkedin');

        $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/linkedin/connect'
        )->assertUnprocessable();
    }

    public function test_connect_returns_authorization_url_with_scopes_and_redirect_uri(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('linkedin');

        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/linkedin/connect'
        );

        $res->assertOk()->assertJsonPath('provider', 'linkedin');
        $url = (string) $res->json('authorization_url');
        $this->assertStringContainsString('https://www.linkedin.com/oauth/v2/authorization', $url);
        $this->assertStringContainsString('w_member_social', urldecode($url));
        $this->assertStringContainsString('/api/v1/social-accounts/callback/linkedin', urldecode($url));
        $this->assertNotSame('', $this->stateFromUrl($url));
    }

    public function test_connect_x_includes_pkce_challenge(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('x');

        $url = $this->connectUrl($owner, $workspace, 'x');

        $this->assertStringContainsString('https://twitter.com/i/oauth2/authorize', $url);
        $this->assertStringContainsString('code_challenge=', $url);
        $this->assertStringContainsString('code_challenge_method=S256', $url);
        $this->assertStringContainsString('offline.access', urldecode($url));
    }

    public function test_connect_enforces_entitlement_limit(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 1);
        config()->set('social.test_provider', true);
        $this->configure('linkedin');

        // Fill the single slot with the test account.
        $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/test/connect'
        )->assertOk();

        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/linkedin/connect'
        );

        $res->assertUnprocessable();
        $this->assertStringContainsString('1 social account', (string) $res->json('errors.provider.0'));
    }

    // -- generic provider callbacks -----------------------------------------

    public function test_linkedin_callback_creates_account_with_encrypted_tokens(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('linkedin');

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'linkedin'));
        $res = $this->hitCallback('linkedin', $state);

        $res->assertRedirect('http://localhost:3000/app/accounts?connected=linkedin&result=success');
        $account = SocialAccount::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        $this->assertSame('linkedin', $account->provider);
        $this->assertSame('li-user-1', $account->provider_account_id);
        $this->assertSame('LinkedIn User', $account->name);
        $this->assertSame('connected', $account->status);
        $this->assertSame('li-access-token', $account->access_token);

        // The DB column holds ciphertext, never the plain token.
        $raw = DB::table('social_accounts')->where('id', $account->getKey())->value('access_token');
        $this->assertNotSame('li-access-token', $raw);
        $this->assertStringNotContainsString('li-access-token', (string) $raw);
    }

    public function test_linkedin_reconnect_updates_row_instead_of_duplicating(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('linkedin');
        $this->createAccount($workspace, $owner, 'linkedin', [
            'provider_account_id' => 'li-user-1',
            'access_token' => 'old-token',
        ]);

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'linkedin'));
        $this->hitCallback('linkedin', $state)->assertRedirect();

        $this->assertSame(1, SocialAccount::query()->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(
            'li-access-token',
            SocialAccount::query()->where('workspace_id', $workspace->getKey())->firstOrFail()->access_token
        );
    }

    public function test_x_callback_with_pkce_creates_account(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('x');

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'x'));
        $this->hitCallback('x', $state)->assertRedirect('http://localhost:3000/app/accounts?connected=x&result=success');

        $account = SocialAccount::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        $this->assertSame('x-user-1', $account->provider_account_id);
        $this->assertSame('xuser', $account->username);
    }

    public function test_tiktok_callback_creates_account(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('tiktok');

        $url = $this->connectUrl($owner, $workspace, 'tiktok');
        $this->assertStringContainsString('client_key=', $url);

        $state = $this->stateFromUrl($url);
        $this->hitCallback('tiktok', $state)->assertRedirect('http://localhost:3000/app/accounts?connected=tiktok&result=success');

        $this->assertSame(
            'tt-open-id-1',
            SocialAccount::query()->where('workspace_id', $workspace->getKey())->firstOrFail()->provider_account_id
        );
    }

    public function test_youtube_callback_creates_channel_account(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('youtube');

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'youtube'));
        $this->hitCallback('youtube', $state)->assertRedirect('http://localhost:3000/app/accounts?connected=youtube&result=success');

        $account = SocialAccount::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        $this->assertSame('yt-channel-1', $account->provider_account_id);
        $this->assertSame('YT Channel', $account->name);
        $this->assertSame('@ytchannel', $account->username);
    }

    public function test_pinterest_callback_creates_account(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('pinterest');

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'pinterest'));
        $this->hitCallback('pinterest', $state)->assertRedirect('http://localhost:3000/app/accounts?connected=pinterest&result=success');

        $account = SocialAccount::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        $this->assertSame('pinuser', $account->provider_account_id);
        $this->assertSame('pinuser', $account->username);
    }

    // -- Facebook page picker ----------------------------------------------

    public function test_facebook_two_pages_redirects_to_picker_then_finalize_connects_chosen_page(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('facebook');
        $this->facebookPages = $this->twoPages();

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'facebook'));
        $res = $this->hitCallback('facebook', $state);

        // No account yet — the browser must pick a Page first.
        $this->assertSame(0, SocialAccount::query()->count());
        $location = $this->location($res);
        $this->assertStringStartsWith('http://localhost:3000/app/accounts/connect/facebook?pending=', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $pending = (string) ($query['pending'] ?? '');
        $this->assertNotSame('', $pending);

        // Pages list for the picker.
        $pages = $this->actingAs($owner)->getJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/facebook/pages?pending=' . $pending
        );
        $pages->assertOk()->assertJsonCount(2, 'pages');
        $this->assertSame('page-2', $pages->json('pages.1.id'));
        $this->assertSame('ig-business-1', $pages->json('pages.0.instagram_business_account_id'));
        $this->assertNull($pages->json('pages.1.instagram_business_account_id'));
        $this->assertStringNotContainsString('access_token', $pages->getContent());

        // Finalize connects the CHOSEN page with the PAGE token, encrypted.
        $done = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/facebook/finalize',
            ['pending' => $pending, 'page_id' => 'page-2']
        );
        $done->assertOk()->assertJsonPath('account.provider_account_id', 'page-2');

        $account = SocialAccount::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        $this->assertSame('facebook', $account->provider);
        $this->assertSame('Second Page', $account->name);
        $this->assertSame('page-token-2', $account->access_token);
        $this->assertSame('connected', $account->status);
        $raw = DB::table('social_accounts')->where('id', $account->getKey())->value('access_token');
        $this->assertStringNotContainsString('page-token-2', (string) $raw);

        // The pending token is spent: a second finalize fails.
        $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/facebook/finalize',
            ['pending' => $pending, 'page_id' => 'page-1']
        )->assertUnprocessable();
    }

    public function test_facebook_single_page_connects_directly(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('facebook');
        $this->facebookPages = [$this->twoPages()[0]];

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'facebook'));
        $this->hitCallback('facebook', $state)
            ->assertRedirect('http://localhost:3000/app/accounts?connected=facebook&result=success');

        $account = SocialAccount::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        $this->assertSame('page-1', $account->provider_account_id);
        $this->assertSame('page-token-1', $account->access_token);
    }

    public function test_facebook_zero_pages_redirects_with_error_and_creates_nothing(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('facebook');
        $this->facebookPages = [];

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'facebook'));
        $res = $this->hitCallback('facebook', $state);

        $this->assertStringStartsWith('http://localhost:3000/app/accounts?result=error', $this->location($res));
        $this->assertStringContainsString('No+Facebook+Page', $this->location($res));
        $this->assertSame(0, SocialAccount::query()->count());
    }

    // -- Instagram -----------------------------------------------------------

    public function test_instagram_connects_page_with_linked_business_account(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('instagram');
        $this->facebookPages = [$this->twoPages()[0]];

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'instagram'));
        $this->hitCallback('instagram', $state)
            ->assertRedirect('http://localhost:3000/app/accounts?connected=instagram&result=success');

        $account = SocialAccount::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        $this->assertSame('instagram', $account->provider);
        $this->assertSame('ig-business-1', $account->provider_account_id);
        $this->assertSame('ig-business', $account->username);
        $this->assertSame('page-token-1', $account->access_token);
        $this->assertSame('page-1', $account->metadata['page_id']);
    }

    public function test_instagram_page_without_business_account_is_rejected_at_finalize(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('instagram');
        $this->facebookPages = $this->twoPages();

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'instagram'));
        $location = $this->location($this->hitCallback('instagram', $state));
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $pending = (string) ($query['pending'] ?? '');

        // Page 2 has no instagram_business_account.
        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/instagram/finalize',
            ['pending' => $pending, 'page_id' => 'page-2']
        );
        $res->assertUnprocessable();
        $this->assertStringContainsString('Instagram business account', (string) $res->json('errors.page_id.0'));
        $this->assertSame(0, SocialAccount::query()->count());
    }

    public function test_instagram_single_page_without_business_account_redirects_with_error(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('instagram');
        $this->facebookPages = [$this->twoPages()[1]];

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'instagram'));
        $res = $this->hitCallback('instagram', $state);

        $this->assertStringStartsWith('http://localhost:3000/app/accounts?result=error', $this->location($res));
        $this->assertSame(0, SocialAccount::query()->count());
    }

    // -- state trust ----------------------------------------------------------

    public function test_tampered_state_redirects_with_error_and_creates_nothing(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('linkedin');

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'linkedin'));
        $tampered = substr($state, 0, -4) . 'XXXX';

        $res = $this->hitCallback('linkedin', $tampered);

        $this->assertStringStartsWith('http://localhost:3000/app/accounts?result=error', $this->location($res));
        $this->assertSame(0, SocialAccount::query()->count());
    }

    public function test_state_cannot_be_replayed(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('linkedin');

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'linkedin'));
        $this->hitCallback('linkedin', $state)->assertRedirect();

        // Second use of the same state: nonce already consumed.
        $res = $this->hitCallback('linkedin', $state);
        $this->assertStringStartsWith('http://localhost:3000/app/accounts?result=error', $this->location($res));
        $this->assertSame(1, SocialAccount::query()->count());
    }

    public function test_callback_state_for_a_workspace_the_user_does_not_own_is_rejected(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        [$otherOwner] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('linkedin');

        // Hand-craft a state whose user does not own the workspace.
        $nonce = Str::random(32);
        Cache::put('social_oauth_nonce:' . $nonce, 1, now()->addMinutes(10));
        $state = encrypt(json_encode([
            'workspace_public_id' => $workspace->public_id,
            'user_id' => $otherOwner->getKey(),
            'provider' => 'linkedin',
            'nonce' => $nonce,
            'exp' => now()->addMinutes(10)->timestamp,
        ]));

        $res = $this->hitCallback('linkedin', $state);

        $this->assertStringStartsWith('http://localhost:3000/app/accounts?result=error', $this->location($res));
        $this->assertSame(0, SocialAccount::query()->count());
    }

    public function test_provider_denial_redirects_with_error_and_creates_nothing(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('linkedin');

        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'linkedin'));
        $res = $this->get('/api/v1/social-accounts/callback/linkedin?' . http_build_query([
            'state' => $state,
            'error' => 'access_denied',
            'error_description' => 'The user denied the request.',
        ]));

        $this->assertStringStartsWith('http://localhost:3000/app/accounts?result=error', $this->location($res));
        $this->assertSame(0, SocialAccount::query()->count());
    }

    public function test_callback_with_wrong_provider_in_state_is_rejected(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('linkedin');
        $this->configure('x');

        // State issued for linkedin, delivered to the x callback.
        $state = $this->stateFromUrl($this->connectUrl($owner, $workspace, 'linkedin'));
        $res = $this->hitCallback('x', $state);

        $this->assertStringStartsWith('http://localhost:3000/app/accounts?result=error', $this->location($res));
        $this->assertSame(0, SocialAccount::query()->count());
    }

    // -- disconnect / refresh / health ---------------------------------------

    public function test_disconnect_nulls_tokens_keeps_row_and_survives_revoke_failure(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('linkedin');
        $account = $this->createAccount($workspace, $owner, 'linkedin');

        // Revocation endpoint answers 500 — local disconnect must still run.
        Http::fake([
            'linkedin.com/*' => Http::response([], 500),
            '*' => Http::response([], 200),
        ]);

        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/' . $account->getKey() . '/disconnect'
        );

        $res->assertOk()->assertJsonPath('status', 'disconnected');
        $account->refresh();
        $this->assertSame('disconnected', $account->status);
        $this->assertNull($account->access_token);
        $this->assertNull($account->refresh_token);
        $this->assertSame(1, SocialAccount::query()->count());
    }

    public function test_disconnect_account_from_another_workspace_is_404(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        [$otherOwner, $otherWorkspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $account = $this->createAccount($otherWorkspace, $otherOwner, 'linkedin');

        $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/' . $account->getKey() . '/disconnect'
        )->assertNotFound();
    }

    public function test_refresh_updates_expiry_and_refresh_failure_marks_error(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('x');
        $account = $this->createAccount($workspace, $owner, 'x', [
            'expires_at' => now()->subHour(),
            'status' => 'expired',
        ]);

        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/' . $account->getKey() . '/refresh'
        );

        $res->assertOk()->assertJsonPath('account.status', 'connected');
        $this->assertNotNull($res->json('account.expires_at'));
        $this->assertTrue(now()->addMinutes(50)->lt(\Carbon\Carbon::parse($res->json('account.expires_at'))));
        $this->assertSame('x-access-token-refreshed', $account->fresh()->access_token);
        $this->assertSame('x-refresh-token-new', $account->fresh()->refresh_token);

        // Now make the provider fail: the row is marked error, still 200.
        $this->failTokenCalls = true;
        $failed = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/' . $account->getKey() . '/refresh'
        );
        $failed->assertOk()->assertJsonPath('account.status', 'error');
        $this->assertStringContainsString('Refresh token expired', (string) $failed->json('account.last_error'));
    }

    public function test_refresh_without_refresh_token_is_422(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $account = $this->createAccount($workspace, $owner, 'linkedin', ['refresh_token' => null]);

        $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/' . $account->getKey() . '/refresh'
        )->assertUnprocessable();
    }

    public function test_health_reports_healthy_expiring_expired_and_error(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);

        $healthy = $this->createAccount($workspace, $owner, 'linkedin', ['expires_at' => now()->addDays(2)]);
        $expiring = $this->createAccount($workspace, $owner, 'x', ['expires_at' => now()->addHours(12)]);
        $expired = $this->createAccount($workspace, $owner, 'tiktok', ['expires_at' => now()->subHour()]);
        $error = $this->createAccount($workspace, $owner, 'pinterest', [
            'status' => 'error',
            'last_error' => 'Refresh token expired.',
        ]);
        $noExpiry = $this->createAccount($workspace, $owner, 'youtube', ['expires_at' => null]);

        $base = '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/';
        $this->actingAs($owner)->getJson($base . $healthy->getKey() . '/health')
            ->assertOk()->assertJsonPath('health', 'healthy')->assertJsonPath('status', 'connected');
        $this->actingAs($owner)->getJson($base . $expiring->getKey() . '/health')
            ->assertOk()->assertJsonPath('health', 'expiring');
        $this->actingAs($owner)->getJson($base . $expired->getKey() . '/health')
            ->assertOk()->assertJsonPath('health', 'expired');
        $this->actingAs($owner)->getJson($base . $error->getKey() . '/health')
            ->assertOk()->assertJsonPath('health', 'error')
            ->assertJsonPath('last_error', 'Refresh token expired.');
        $this->actingAs($owner)->getJson($base . $noExpiry->getKey() . '/health')
            ->assertOk()->assertJsonPath('health', 'healthy');
    }

    // -- refresh command ------------------------------------------------------

    public function test_refresh_command_refreshes_expiring_accounts_and_reports_counts(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->configure('x');
        $expiring = $this->createAccount($workspace, $owner, 'x', [
            'expires_at' => now()->addHours(12),
        ]);
        $farFuture = $this->createAccount($workspace, $owner, 'linkedin', [
            'provider_account_id' => 'li-far-future',
            'expires_at' => now()->addDays(30),
        ]);
        $testAccount = $this->createAccount($workspace, $owner, 'test', [
            'provider_account_id' => 'test-1',
            'is_test' => true,
            'expires_at' => now()->addHours(1),
        ]);

        $this->artisan('social:refresh-tokens')
            ->expectsOutput('Social tokens: 1 refreshed, 0 failed, 1 skipped.')
            ->assertExitCode(0);

        $this->assertSame('x-access-token-refreshed', $expiring->fresh()->access_token);
        $this->assertSame('linkedin-access-token', $farFuture->fresh()->access_token);
        $this->assertSame('test-access-token', $testAccount->fresh()->access_token);
    }

    // -- test provider ---------------------------------------------------------

    public function test_test_provider_hidden_and_404_when_flag_off(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);

        $list = $this->actingAs($owner)->getJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts'
        );
        $list->assertOk()->assertJsonCount(7, 'providers');

        $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/test/connect'
        )->assertNotFound();
    }

    public function test_test_provider_connects_instantly_with_no_http_calls_when_on(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        config()->set('social.test_provider', true);

        $list = $this->actingAs($owner)->getJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts'
        );
        $list->assertOk()->assertJsonCount(8, 'providers');
        $this->assertSame('test', $list->json('providers.7.provider'));

        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/test/connect'
        );
        $res->assertOk()
            ->assertJsonPath('provider', 'test')
            ->assertJsonPath('connected', true)
            ->assertJsonPath('account.name', 'Test Network Account')
            ->assertJsonPath('account.username', 'test-account')
            ->assertJsonPath('account.is_test', true);

        $account = SocialAccount::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        $this->assertSame('test-access-token', $account->access_token);
        $this->assertTrue($account->is_test);

        Http::assertNothingSent();

        // Reconnecting updates the same row, never a duplicate.
        $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/test/connect'
        )->assertOk();
        $this->assertSame(1, SocialAccount::query()->where('workspace_id', $workspace->getKey())->count());

        // The list now shows the test account and counts the slot.
        $after = $this->actingAs($owner)->getJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts'
        );
        $after->assertJsonPath('limit.connected_count', 1);
        $this->assertSame('test-account', $after->json('providers.7.accounts.0.username'));
    }

    public function test_test_provider_is_404_in_production_even_with_flag_true(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        config()->set('social.test_provider', true);
        app()->detectEnvironment(fn () => 'production');

        $list = $this->actingAs($owner)->getJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts'
        );
        $list->assertOk()->assertJsonCount(7, 'providers');

        $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts/test/connect'
        )->assertNotFound();
    }

    // -- list shape after a connect -------------------------------------------

    public function test_list_shows_connected_account_and_counts_slot_without_tokens(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, 5);
        $this->createAccount($workspace, $owner, 'linkedin');
        $this->createAccount($workspace, $owner, 'x', [
            'provider_account_id' => 'x-account-2',
            'status' => 'disconnected',
        ]);

        $res = $this->actingAs($owner)->getJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/social-accounts'
        );

        $res->assertOk()->assertJsonPath('limit.connected_count', 1);
        $this->assertCount(1, $res->json('providers.2.accounts'));
        $this->assertSame('linkedin', $res->json('providers.2.accounts.0.provider'));
        // Disconnected rows are excluded from the list entirely.
        $this->assertCount(0, $res->json('providers.3.accounts'));
        $this->assertStringNotContainsString('access_token', $res->getContent());
    }
}
