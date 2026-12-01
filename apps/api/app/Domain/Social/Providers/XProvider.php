<?php

namespace App\Domain\Social\Providers;

use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\Data\SocialTokens;
use App\Domain\Social\OAuth2Provider;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * X (API v2, OAuth 2.0 with PKCE S256 — required by X for this flow).
 * Token requests authenticate with HTTP Basic (base64 client_id:secret)
 * instead of client credentials in the body.
 */
class XProvider extends OAuth2Provider
{
    public function requiresPkce(): bool
    {
        return true;
    }

    public function exchangeCode(string $code, ?string $codeVerifier = null): SocialTokens
    {
        $form = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => \App\Domain\Social\SocialProviderFactory::redirectUri($this->key),
            'client_id' => $this->config['client_id'],
        ];

        if ($codeVerifier !== null) {
            $form['code_verifier'] = $codeVerifier;
        }

        return $this->parseTokens($this->tokenRequest($form, $this->tokenHeaders()));
    }

    public function refreshToken(string $refreshToken): SocialTokens
    {
        return $this->parseTokens($this->tokenRequest([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->config['client_id'],
        ], $this->tokenHeaders()));
    }

    public function revokeToken(string $token): void
    {
        $url = $this->config['revocation_url'] ?? null;
        if (!is_string($url) || $url === '') {
            return;
        }

        try {
            Http::timeout(3)->asForm()
                ->withHeaders($this->tokenHeaders())
                ->post($url, ['client_id' => $this->config['client_id'], 'token' => $token]);
        } catch (Throwable) {
            // Best effort by contract.
        }
    }

    protected function tokenHeaders(): array
    {
        return [
            'Authorization' => 'Basic '.base64_encode(
                (string) $this->config['client_id'].':'.(string) $this->config['client_secret']
            ),
        ];
    }

    protected function parseProfile(array $data): SocialProfile
    {
        $user = is_array($data['data'] ?? null) ? $data['data'] : $data;

        return new SocialProfile(
            providerAccountId: (string) ($user['id'] ?? ''),
            name: isset($user['name']) ? (string) $user['name'] : null,
            username: isset($user['username']) ? (string) $user['username'] : null,
            avatarUrl: isset($user['profile_image_url']) ? (string) $user['profile_image_url'] : null,
        );
    }
}
