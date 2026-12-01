<?php

namespace App\Domain\Social\Providers;

use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\Data\SocialTokens;
use App\Domain\Social\OAuth2Provider;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * TikTok (Login Kit / Video Kit, v2). TikTok names the client id
 * `client_key` in every request — including the authorize URL — and the
 * token endpoint takes client_key + client_secret in the form body.
 */
class TikTokProvider extends OAuth2Provider
{
    public function exchangeCode(string $code, ?string $codeVerifier = null): SocialTokens
    {
        return $this->parseTokens($this->tokenRequest([
            'client_key' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => \App\Domain\Social\SocialProviderFactory::redirectUri($this->key),
        ]));
    }

    public function refreshToken(string $refreshToken): SocialTokens
    {
        return $this->parseTokens($this->tokenRequest([
            'client_key' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]));
    }

    public function revokeToken(string $token): void
    {
        $url = $this->config['revocation_url'] ?? null;
        if (!is_string($url) || $url === '') {
            return;
        }

        try {
            Http::timeout(3)->asForm()->post($url, [
                'client_key' => $this->config['client_id'],
                'token' => $token,
            ]);
        } catch (Throwable) {
            // Best effort by contract.
        }
    }

    protected function parseProfile(array $data): SocialProfile
    {
        $user = is_array($data['data']['user'] ?? null) ? $data['data']['user'] : [];

        return new SocialProfile(
            providerAccountId: (string) ($user['open_id'] ?? ''),
            name: isset($user['display_name']) ? (string) $user['display_name'] : null,
            username: isset($user['display_name']) ? (string) $user['display_name'] : null,
            avatarUrl: isset($user['avatar_url']) ? (string) $user['avatar_url'] : null,
        );
    }
}
