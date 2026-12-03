<?php

namespace App\Domain\Social;

use App\Domain\Social\Contracts\SocialProvider;
use App\Domain\Social\Data\PublishResult;
use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\Data\SocialTokens;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Support\Str;

/**
 * Dev-only fake provider (Module 9 test mode). Performs NO external HTTP
 * calls and returns plainly fake values. Only ever built when
 * TestSocialProvider::enabled() is true — the factory refuses otherwise.
 */
final class TestSocialNetworkDriver implements SocialProvider
{
    public function key(): string
    {
        return 'test';
    }

    public function label(): string
    {
        return 'Test Network';
    }

    public function configured(): bool
    {
        return true;
    }

    public function requiresPkce(): bool
    {
        return false;
    }

    public function scopes(): array
    {
        return ['test.read', 'test.write'];
    }

    public function authorizationUrl(string $state, ?string $codeChallenge = null): string
    {
        // Never used — connect short-circuits for the test provider — but
        // kept honest so nothing can mistake it for a real redirect.
        return 'test://no-redirect';
    }

    public function exchangeCode(string $code, ?string $codeVerifier = null): SocialTokens
    {
        return new SocialTokens('test-access-token', 'test-refresh-token', 'Bearer', 3600);
    }

    public function refreshToken(string $refreshToken): SocialTokens
    {
        return new SocialTokens('test-access-token', 'test-refresh-token', 'Bearer', 3600);
    }

    public function fetchProfile(string $accessToken): SocialProfile
    {
        return new SocialProfile(
            providerAccountId: 'test-account',
            name: 'Test Network Account',
            username: 'test-account',
            avatarUrl: null,
        );
    }

    public function revokeToken(string $token): void
    {
        // Nothing remote to revoke.
    }

    /**
     * Simulated publish: no HTTP call, plainly fake ids/URLs. The job
     * stores these exactly like a real provider result, so the whole
     * publish chain (claim → publish → status roll-up → retry) can be
     * exercised end to end without a provider account. A video post
     * gets a fake /videos/ URL; text and photo posts get /posts/.
     */
    public function publish(SocialAccount $account, Post $post): PublishResult
    {
        $urlPath = $post->video() !== null ? 'videos' : 'posts';

        return new PublishResult(
            'test-'.Str::random(12),
            'https://example.test/'.$urlPath.'/'.Str::random(12),
            isTest: true,
        );
    }
}
