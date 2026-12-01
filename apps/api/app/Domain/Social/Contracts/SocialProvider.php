<?php

namespace App\Domain\Social\Contracts;

use App\Domain\Social\Data\PublishResult;
use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\Data\SocialTokens;
use App\Domain\Social\Exceptions\PublishFailedException;
use App\Domain\Social\Exceptions\PublishNotSupportedException;
use App\Domain\Social\Exceptions\SocialProviderException;
use App\Models\Post;
use App\Models\SocialAccount;

interface SocialProvider
{
    /** Config key, e.g. 'facebook'. */
    public function key(): string;

    public function label(): string;

    /** True only when client_id AND client_secret are both present. */
    public function configured(): bool;

    /** True when the provider requires PKCE (X). */
    public function requiresPkce(): bool;

    public function scopes(): array;

    /** Full authorization URL the browser is redirected to. */
    public function authorizationUrl(string $state, ?string $codeChallenge = null): string;

    /**
     * @throws SocialProviderException on any provider-side failure.
     */
    public function exchangeCode(string $code, ?string $codeVerifier = null): SocialTokens;

    /**
     * @throws SocialProviderException on any provider-side failure.
     */
    public function refreshToken(string $refreshToken): SocialTokens;

    /**
     * @throws SocialProviderException on any provider-side failure.
     */
    public function fetchProfile(string $accessToken): SocialProfile;

    /**
     * Best effort: must never throw. A failed revocation must not block
     * the local disconnect — the tokens are nulled locally regardless.
     */
    public function revokeToken(string $token): void;

    /**
     * Publish a post to this provider (Module 10, docs 7.2).
     *
     * The account's stored token is decrypted server-side only and is
     * never logged or returned. The base driver throws
     * PublishNotSupportedException — only providers with a real publish
     * implementation (Facebook, test) override this.
     *
     * @throws PublishNotSupportedException when publishing is not built for this provider.
     * @throws PublishFailedException on any provider-side publish failure.
     */
    public function publish(SocialAccount $account, Post $post): PublishResult;
}
