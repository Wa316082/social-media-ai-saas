<?php

namespace App\Domain\Social;

use App\Domain\Billing\Services\WorkspaceEntitlementService;
use App\Domain\Social\Contracts\SocialProvider;
use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\Data\SocialTokens;
use App\Domain\Social\Exceptions\InvalidSocialStateException;
use App\Domain\Social\Exceptions\SocialProviderException;
use App\Domain\Social\Providers\FacebookProvider;
use App\Enums\PlanFeature;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\TestSocialProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Orchestrates the social OAuth lifecycle (Module 9, docs Phase 7.1).
 *
 * Trust boundaries:
 * - The callback has NO auth:sanctum — the encrypted state is the only
 *   trust. It is decrypted, checked for provider match + expiry, its
 *   nonce must exist in cache (single use), and the workspace in it must
 *   exist and be owned by the user in it. Anything else redirects to the
 *   web app with result=error — never a raw error page, never a 500.
 * - Tokens are only ever handled in memory; the model encrypts them at
 *   rest and SocialAccountPresenter is the only public shape.
 */
final class SocialConnectionService
{
    public function __construct(
        private WorkspaceEntitlementService $entitlements,
    ) {}

    // -- list ---------------------------------------------------------------

    public function listData(Workspace $workspace): array
    {
        $allowance = $this->entitlements->allowance($workspace, PlanFeature::SocialAccounts);
        $count = $this->connectedCount($workspace);

        $accounts = SocialAccount::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('status', SocialAccount::SLOT_STATUSES)
            ->orderBy('id')
            ->get()
            ->groupBy('provider');

        $providers = [];
        foreach (SocialProviderFactory::ORDER as $provider) {
            $providers[] = [
                'provider' => $provider,
                'label' => SocialProviderFactory::label($provider),
                'configured' => SocialProviderFactory::configured($provider),
                'accounts' => SocialAccountPresenter::collection($accounts->get($provider, collect())),
            ];
        }

        if (TestSocialProvider::enabled()) {
            $providers[] = [
                'provider' => SocialAccount::TEST_PROVIDER,
                'label' => SocialProviderFactory::label(SocialAccount::TEST_PROVIDER),
                'configured' => true,
                'accounts' => SocialAccountPresenter::collection($accounts->get(SocialAccount::TEST_PROVIDER, collect())),
            ];
        }

        return [
            'providers' => $providers,
            'limit' => [
                'allowed' => $allowance->enabled,
                // Denied -> null; allowed with a null limit means unlimited.
                'limit' => $allowance->enabled ? $allowance->limit : null,
                'connected_count' => $count,
            ],
        ];
    }

    public function connectedCount(Workspace $workspace): int
    {
        return SocialAccount::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('status', SocialAccount::SLOT_STATUSES)
            ->count();
    }

    // -- connect ------------------------------------------------------------

    /**
     * @return array{provider: string, authorization_url?: string, connected?: bool, account?: array}
     */
    public function connect(Workspace $workspace, User $user, string $provider): array
    {
        if ($provider === SocialAccount::TEST_PROVIDER) {
            abort_unless(TestSocialProvider::enabled(), 404);
            $this->assertSlotAvailable($workspace);

            return [
                'provider' => SocialAccount::TEST_PROVIDER,
                'connected' => true,
                'account' => SocialAccountPresenter::toArray($this->createTestAccount($workspace, $user)),
            ];
        }

        $driver = SocialProviderFactory::make($provider);
        abort_unless($driver !== null, 404);

        $this->assertSlotAvailable($workspace);

        if (!$driver->configured()) {
            throw ValidationException::withMessages([
                'provider' => [$driver->label().' is not configured — add the app credentials to connect it.'],
            ]);
        }

        $codeVerifier = $driver->requiresPkce() ? SocialProviderFactory::pkceVerifier() : null;
        $state = $this->buildState($workspace, $user, $provider, $codeVerifier);

        return [
            'provider' => $provider,
            'authorization_url' => $driver->authorizationUrl(
                $state,
                $codeVerifier !== null ? SocialProviderFactory::pkceChallenge($codeVerifier) : null,
            ),
        ];
    }

    // -- callback -----------------------------------------------------------

    /**
     * Handles GET /api/v1/social-accounts/callback/{provider}. Returns the
     * web-app URL to redirect the browser to — always, even on failure.
     */
    public function handleCallback(string $provider, Request $request): string
    {
        $web = rtrim((string) config('app.web_url', 'http://localhost:3000'), '/');
        $error = fn (string $message): string => $web.'/app/accounts?'.http_build_query([
            'result' => 'error',
            'message' => Str::limit($message, 120),
        ]);
        $success = $web.'/app/accounts?'.http_build_query([
            'connected' => $provider,
            'result' => 'success',
        ]);

        $driver = SocialProviderFactory::make($provider);
        if ($driver === null || $provider === SocialAccount::TEST_PROVIDER) {
            // The test provider connects instantly in connect() and never
            // issues a callback state — a callback for it is always bogus.
            return $error('Unknown provider.');
        }

        try {
            $stateParam = $request->query('state');
            $state = $this->verifyState(is_string($stateParam) ? $stateParam : '', $provider);
        } catch (InvalidSocialStateException) {
            return $error('The connection request expired or was tampered with. Please try again.');
        }

        $workspace = Workspace::query()->where('public_id', $state['workspace_public_id'])->first();
        $user = User::query()->find($state['user_id']);
        if ($workspace === null || $user === null || (int) $workspace->owner_id !== (int) $user->getKey()) {
            return $error('The connection request is not valid for this workspace.');
        }

        if ($request->query('error') !== null) {
            $denied = is_string($request->query('error_description')) && $request->query('error_description') !== ''
                ? (string) $request->query('error_description')
                : 'Connection was cancelled at the provider.';

            return $error($denied);
        }

        $code = $request->query('code');
        if (!is_string($code) || $code === '') {
            return $error('The provider did not return an authorization code.');
        }

        try {
            $tokens = $driver->exchangeCode($code, $state['code_verifier'] ?? null);
        } catch (SocialProviderException $e) {
            return $error($e->getMessage());
        }

        if ($provider === 'facebook' || $provider === 'instagram') {
            return $this->handleFacebookCallback($workspace, $user, $provider, $driver, $tokens, $error, $success);
        }

        try {
            $profile = $driver->fetchProfile($tokens->accessToken);
        } catch (SocialProviderException $e) {
            return $error($e->getMessage());
        }

        try {
            $this->upsertAccount($workspace, $user, $provider, $profile, $tokens, $driver->scopes(), []);
        } catch (ValidationException $e) {
            return $error((string) (array_values($e->errors())[0][0] ?? 'This workspace cannot add another social account.'));
        }

        return $success;
    }

    // -- Facebook / Instagram page picker -----------------------------------

    /**
     * Pages for the pending picker (GET .../facebook/pages?pending=…).
     * The pending token is the only credential; it must belong to this
     * workspace and user. Pages are re-fetched live from Facebook.
     *
     * @return array<int, array{id: string, name: string, category: ?string, instagram_business_account_id: ?string}>
     */
    public function pendingPages(Workspace $workspace, User $user, string $provider, string $pendingToken): array
    {
        $pending = $this->readPending($pendingToken, $provider, $workspace, $user);

        /** @var FacebookProvider $driver */
        $driver = SocialProviderFactory::make($provider);
        if (!$driver instanceof FacebookProvider) {
            abort(404);
        }

        try {
            $pages = $driver->fetchPages($pending['user_access_token']);
        } catch (SocialProviderException $e) {
            throw ValidationException::withMessages(['pending' => [$e->getMessage()]]);
        }

        return array_map(fn (array $page): array => [
            'id' => $page['id'],
            'name' => $page['name'],
            'category' => $page['category'],
            'instagram_business_account_id' => $page['instagram_business_account_id'],
        ], $pages);
    }

    public function finalizePage(Workspace $workspace, User $user, string $provider, string $pendingToken, string $pageId): SocialAccount
    {
        $pending = $this->readPending($pendingToken, $provider, $workspace, $user);

        /** @var FacebookProvider $driver */
        $driver = SocialProviderFactory::make($provider);
        if (!$driver instanceof FacebookProvider) {
            abort(404);
        }

        try {
            $pages = $driver->fetchPages($pending['user_access_token']);
        } catch (SocialProviderException $e) {
            throw ValidationException::withMessages(['pending' => [$e->getMessage()]]);
        }

        $page = null;
        foreach ($pages as $candidate) {
            if ($candidate['id'] === $pageId) {
                $page = $candidate;
                break;
            }
        }

        if ($page === null) {
            throw ValidationException::withMessages(['page_id' => ['That Page was not found for this account.']]);
        }

        $tokens = new SocialTokens(
            accessToken: $pending['user_access_token'],
            refreshToken: $pending['user_access_token'],
            tokenType: 'Bearer',
            expiresIn: $pending['expires_in'],
        );

        $account = $this->connectPage($workspace, $user, $provider, $driver, $page, $tokens);

        Cache::forget('social_pending:'.$pendingToken);

        return $account;
    }

    // -- disconnect / refresh / health --------------------------------------

    public function disconnectAccount(SocialAccount $account): void
    {
        // Best effort, short timeout, and never blocking: the driver
        // contract swallows provider failures; this guard covers the
        // factory returning null (test driver removed, etc.).
        $token = $account->access_token;
        if ($token !== null && !$account->is_test) {
            try {
                SocialProviderFactory::make($account->provider)?->revokeToken($token);
            } catch (Throwable) {
                // Local disconnect proceeds regardless.
            }
        }

        $account->forceFill([
            'access_token' => null,
            'refresh_token' => null,
            'token_type' => null,
            'status' => 'disconnected',
        ])->save();
    }

    public function refreshAccount(SocialAccount $account): SocialAccount
    {
        if ($account->refresh_token === null) {
            throw ValidationException::withMessages([
                'account' => ['This account has no refresh token, so it cannot be refreshed. Reconnect it instead.'],
            ]);
        }

        $driver = SocialProviderFactory::make($account->provider);

        if ($driver === null) {
            $account->forceFill([
                'status' => 'error',
                'last_error' => 'Unknown provider.',
            ])->save();

            return $account->fresh();
        }

        try {
            if ($driver instanceof FacebookProvider) {
                $this->refreshFacebookAccount($account, $driver);
            } else {
                $tokens = $driver->refreshToken($account->refresh_token);
                $account->forceFill([
                    'access_token' => $tokens->accessToken,
                    'refresh_token' => $tokens->refreshToken ?? $account->refresh_token,
                    'token_type' => $tokens->tokenType,
                    'expires_at' => $tokens->expiresAt(),
                    'status' => 'connected',
                    'last_error' => null,
                    'last_refreshed_at' => now(),
                ])->save();
            }
        } catch (SocialProviderException $e) {
            $account->forceFill([
                'status' => 'error',
                'last_error' => Str::limit($e->getMessage(), 200),
            ])->save();
        }

        return $account->fresh();
    }

    /** @return array{health: string, status: string, expires_at: ?string, last_error: ?string} */
    public function health(SocialAccount $account): array
    {
        if ($account->status === 'error' || $account->last_error !== null) {
            $health = 'error';
        } elseif ($account->status === 'disconnected') {
            // Not covered by the four spec states; the connection is
            // unusable, so it reports as error with its real status.
            $health = 'error';
        } elseif ($account->status === 'expired' || ($account->expires_at !== null && $account->expires_at->isPast())) {
            $health = 'expired';
        } elseif ($account->expires_at !== null && $account->expires_at->isBefore(now()->addHours(24))) {
            $health = 'expiring';
        } else {
            $health = 'healthy';
        }

        return [
            'health' => $health,
            'status' => $account->status,
            'expires_at' => $account->expires_at?->toIso8601String(),
            'last_error' => $account->last_error,
        ];
    }

    // -- internals ----------------------------------------------------------

    private function assertSlotAvailable(Workspace $workspace): void
    {
        $allowance = $this->entitlements->allowance($workspace, PlanFeature::SocialAccounts);

        if (!$allowance->enabled) {
            throw ValidationException::withMessages([
                'provider' => ['Your plan does not include social accounts.'],
            ]);
        }

        $count = $this->connectedCount($workspace);

        if ($allowance->limit !== null && $count >= $allowance->limit) {
            throw ValidationException::withMessages([
                'provider' => ["Your plan allows {$allowance->limit} social account(s) and {$count} are already connected."],
            ]);
        }
    }

    /**
     * A reconnect of an already-stored provider_account_id never counts
     * against the limit; a brand-new account does.
     */
    private function assertSlotAvailableFor(Workspace $workspace, string $provider, string $providerAccountId): void
    {
        $exists = SocialAccount::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('provider', $provider)
            ->where('provider_account_id', $providerAccountId)
            ->exists();

        if (!$exists) {
            $this->assertSlotAvailable($workspace);
        }
    }

    private function createTestAccount(Workspace $workspace, User $user): SocialAccount
    {
        return SocialAccount::query()->updateOrCreate(
            [
                'workspace_id' => $workspace->getKey(),
                'provider' => SocialAccount::TEST_PROVIDER,
                // Stable per workspace: reconnecting the test provider
                // updates this row instead of creating duplicates.
                'provider_account_id' => 'test-'.$workspace->getKey(),
            ],
            [
                'name' => 'Test Network Account',
                'username' => 'test-account',
                'avatar_url' => null,
                'scopes' => ['test.read', 'test.write'],
                'status' => 'connected',
                'access_token' => 'test-access-token',
                'refresh_token' => 'test-refresh-token',
                'token_type' => 'Bearer',
                'expires_at' => now()->addHour(),
                'metadata' => null,
                'last_refreshed_at' => now(),
                'last_error' => null,
                'is_test' => true,
                'connected_by' => $user->getKey(),
            ],
        );
    }

    private function upsertAccount(
        Workspace $workspace,
        User $user,
        string $provider,
        SocialProfile $profile,
        SocialTokens $tokens,
        array $scopes,
        array $metadata,
    ): SocialAccount {
        $this->assertSlotAvailableFor($workspace, $provider, $profile->providerAccountId);

        return SocialAccount::query()->updateOrCreate(
            [
                'workspace_id' => $workspace->getKey(),
                'provider' => $provider,
                'provider_account_id' => $profile->providerAccountId,
            ],
            [
                'name' => $profile->name,
                'username' => $profile->username,
                'avatar_url' => $profile->avatarUrl,
                'scopes' => $scopes,
                'status' => 'connected',
                'access_token' => $tokens->accessToken,
                'refresh_token' => $tokens->refreshToken,
                'token_type' => $tokens->tokenType,
                'expires_at' => $tokens->expiresAt(),
                'metadata' => $metadata !== [] ? $metadata : null,
                'last_refreshed_at' => now(),
                'last_error' => null,
                'is_test' => false,
                'connected_by' => $user->getKey(),
            ],
        );
    }

    /**
     * Facebook/Instagram callback after the token exchange: pick the Page.
     * Returns the web-app redirect URL (success, picker, or error).
     */
    private function handleFacebookCallback(
        Workspace $workspace,
        User $user,
        string $provider,
        SocialProvider $driver,
        SocialTokens $tokens,
        callable $error,
        string $success,
    ): string {
        if (!$driver instanceof FacebookProvider) {
            return $error('The Facebook driver is misconfigured.');
        }

        try {
            $pages = $driver->fetchPages($tokens->accessToken);
        } catch (SocialProviderException $e) {
            return $error($e->getMessage());
        }

        if ($pages === []) {
            return $error('No Facebook Page found for this account. Create a Page first, then connect it.');
        }

        if (count($pages) === 1) {
            try {
                $this->connectPage($workspace, $user, $provider, $driver, $pages[0], $tokens);
            } catch (ValidationException $e) {
                return $error((string) (array_values($e->errors())[0][0] ?? 'This workspace cannot add another social account.'));
            } catch (SocialProviderException $e) {
                return $error($e->getMessage());
            }

            return $success;
        }

        // 2+ pages: never silently pick one. Park the long-lived user
        // token (encrypted) in cache and send the browser to the picker.
        $pendingToken = Str::random(40);
        Cache::put(
            'social_pending:'.$pendingToken,
            encrypt(json_encode([
                'workspace_public_id' => $workspace->public_id,
                'user_id' => $user->getKey(),
                'provider' => $provider,
                'user_access_token' => $tokens->accessToken,
                'expires_in' => $tokens->expiresIn,
            ])),
            now()->addMinutes((int) config('social.state_ttl_minutes', 10)),
        );

        $web = rtrim((string) config('app.web_url', 'http://localhost:3000'), '/');

        return $web.'/app/accounts/connect/'.$provider.'?'.http_build_query(['pending' => $pendingToken]);
    }

    /**
     * Connect one Facebook Page (or its Instagram business account).
     * The stored access token is the PAGE token; the long-lived user
     * token is kept as refresh_token so refresh can re-fetch the Page.
     */
    private function connectPage(
        Workspace $workspace,
        User $user,
        string $provider,
        FacebookProvider $driver,
        array $page,
        SocialTokens $userTokens,
    ): SocialAccount {
        if ($provider === 'instagram') {
            $igId = $page['instagram_business_account_id'] ?? null;
            if ($igId === null) {
                throw ValidationException::withMessages([
                    'page_id' => ['That Page has no linked Instagram business account. Link one in Meta Business Suite first.'],
                ]);
            }

            try {
                $igProfile = $driver->fetchInstagramProfile($igId, $page['access_token']);
            } catch (SocialProviderException $e) {
                throw ValidationException::withMessages(['page_id' => [$e->getMessage()]]);
            }

            $this->assertSlotAvailableFor($workspace, $provider, $igId);

            return SocialAccount::query()->updateOrCreate(
                [
                    'workspace_id' => $workspace->getKey(),
                    'provider' => $provider,
                    'provider_account_id' => $igId,
                ],
                [
                    'name' => $page['name'] !== '' ? $page['name'] : $igProfile->name,
                    'username' => $igProfile->username,
                    'avatar_url' => $igProfile->avatarUrl,
                    'scopes' => $driver->scopes(),
                    'status' => 'connected',
                    'access_token' => $page['access_token'],
                    'refresh_token' => $userTokens->accessToken,
                    'token_type' => 'Bearer',
                    'expires_at' => $userTokens->expiresAt(),
                    'metadata' => [
                        'page_id' => $page['id'],
                        'page_name' => $page['name'],
                        'category' => $page['category'],
                    ],
                    'last_refreshed_at' => now(),
                    'last_error' => null,
                    'is_test' => false,
                    'connected_by' => $user->getKey(),
                ],
            );
        }

        $this->assertSlotAvailableFor($workspace, $provider, $page['id']);

        return SocialAccount::query()->updateOrCreate(
            [
                'workspace_id' => $workspace->getKey(),
                'provider' => $provider,
                'provider_account_id' => $page['id'],
            ],
            [
                'name' => $page['name'],
                'username' => null,
                'avatar_url' => null,
                'scopes' => $driver->scopes(),
                'status' => 'connected',
                'access_token' => $page['access_token'],
                'refresh_token' => $userTokens->accessToken,
                'token_type' => 'Bearer',
                'expires_at' => $userTokens->expiresAt(),
                'metadata' => ['category' => $page['category']],
                'last_refreshed_at' => now(),
                'last_error' => null,
                'is_test' => false,
                'connected_by' => $user->getKey(),
            ],
        );
    }

    /**
     * Facebook refresh: re-exchange the stored long-lived user token,
     * then re-fetch the Page to get a fresh Page token.
     */
    private function refreshFacebookAccount(SocialAccount $account, FacebookProvider $driver): void
    {
        $tokens = $driver->refreshToken($account->refresh_token);
        $pages = $driver->fetchPages($tokens->accessToken);

        $pageId = $account->provider === 'instagram'
            ? (string) ($account->metadata['page_id'] ?? '')
            : $account->provider_account_id;

        $page = null;
        foreach ($pages as $candidate) {
            if ($candidate['id'] === $pageId) {
                $page = $candidate;
                break;
            }
        }

        if ($page === null) {
            throw SocialProviderException::short('The connected Page could not be found anymore. Reconnect it.');
        }

        $account->forceFill([
            'access_token' => $page['access_token'],
            'refresh_token' => $tokens->accessToken,
            'token_type' => 'Bearer',
            'expires_at' => $tokens->expiresAt(),
            'status' => 'connected',
            'last_error' => null,
            'last_refreshed_at' => now(),
        ])->save();
    }

    // -- state + pending ----------------------------------------------------

    private function buildState(Workspace $workspace, User $user, string $provider, ?string $codeVerifier): string
    {
        $ttl = (int) config('social.state_ttl_minutes', 10);
        $nonce = Str::random(32);

        Cache::put('social_oauth_nonce:'.$nonce, 1, now()->addMinutes($ttl));

        $payload = [
            'workspace_public_id' => $workspace->public_id,
            'user_id' => $user->getKey(),
            'provider' => $provider,
            'nonce' => $nonce,
            'exp' => now()->addMinutes($ttl)->timestamp,
        ];

        if ($codeVerifier !== null) {
            $payload['code_verifier'] = $codeVerifier;
        }

        return encrypt(json_encode($payload));
    }

    /** @return array{workspace_public_id: string, user_id: int, provider: string, nonce: string, exp: int, code_verifier?: string} */
    private function verifyState(string $state, string $provider): array
    {
        try {
            $decoded = json_decode(decrypt($state), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new InvalidSocialStateException('State could not be decrypted.');
        }

        if (
            !is_array($decoded)
            || ($decoded['provider'] ?? null) !== $provider
            || !isset($decoded['workspace_public_id'], $decoded['user_id'], $decoded['nonce'], $decoded['exp'])
            || !is_string($decoded['workspace_public_id'])
            || !is_string($decoded['nonce'])
            || (int) $decoded['exp'] <= now()->timestamp
        ) {
            throw new InvalidSocialStateException('State failed validation.');
        }

        // Single use: the nonce must be in cache (written at connect) and
        // is consumed here. A replayed or forged state has no nonce.
        if (Cache::pull('social_oauth_nonce:'.$decoded['nonce']) === null) {
            throw new InvalidSocialStateException('State nonce was already used or never issued.');
        }

        return $decoded;
    }

    /** @return array{workspace_public_id: string, user_id: int, provider: string, user_access_token: string, expires_in: ?int} */
    private function readPending(string $pendingToken, string $provider, Workspace $workspace, User $user): array
    {
        $stored = Cache::get('social_pending:'.$pendingToken);

        if (!is_string($stored)) {
            throw ValidationException::withMessages([
                'pending' => ['This connection request expired. Start the connection again.'],
            ]);
        }

        try {
            $pending = json_decode(decrypt($stored), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'pending' => ['This connection request is not valid. Start the connection again.'],
            ]);
        }

        if (
            !is_array($pending)
            || ($pending['provider'] ?? null) !== $provider
            || ($pending['workspace_public_id'] ?? null) !== $workspace->public_id
            || (int) ($pending['user_id'] ?? 0) !== (int) $user->getKey()
            || !isset($pending['user_access_token'])
        ) {
            throw ValidationException::withMessages([
                'pending' => ['This connection request is not valid for this workspace.'],
            ]);
        }

        return $pending;
    }
}
