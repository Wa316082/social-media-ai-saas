<?php

namespace App\Domain\Social\Contracts;

use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\Data\SocialTokens;
use App\Domain\Social\Exceptions\SocialProviderException;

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
}
