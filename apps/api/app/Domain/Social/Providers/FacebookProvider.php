<?php

namespace App\Domain\Social\Providers;

use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\Data\SocialTokens;
use App\Domain\Social\Exceptions\SocialProviderException;
use App\Domain\Social\OAuth2Provider;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Facebook (Graph API v21.0).
 *
 * A connected "account" is a Facebook PAGE, not the user: the user token
 * is exchanged for a long-lived token, /me/accounts lists the Pages the
 * user manages, and the Page's own access token is what gets stored
 * (that is the token publishing uses). The user token itself is never
 * stored — it only lives in the short-lived pending-picker cache.
 */
class FacebookProvider extends OAuth2Provider
{
    public function exchangeCode(string $code, ?string $codeVerifier = null): SocialTokens
    {
        // 1. Short-lived user token (GET — the documented Graph flow).
        $short = $this->graphTokenGet([
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'redirect_uri' => \App\Domain\Social\SocialProviderFactory::redirectUri($this->key),
            'code' => $code,
        ]);

        if (!isset($short['access_token']) || !is_string($short['access_token'])) {
            throw SocialProviderException::short('Facebook did not return an access token.');
        }

        // 2. Short-lived -> long-lived user token (~60 days).
        $long = $this->graphTokenGet([
            'grant_type' => 'fb_exchange_token',
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'fb_exchange_token' => $short['access_token'],
        ]);

        return $this->parseTokens($long);
    }

    public function refreshToken(string $refreshToken): SocialTokens
    {
        // Facebook has no refresh-token grant: a long-lived token is
        // renewed by exchanging it for a fresh long-lived token. The
        // stored "refresh" value for a Facebook account IS the current
        // long-lived user token; the page token is re-fetched by callers
        // after refresh where needed.
        $long = $this->graphTokenGet([
            'grant_type' => 'fb_exchange_token',
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'fb_exchange_token' => $refreshToken,
        ]);

        return $this->parseTokens($long);
    }

    /**
     * Pages the user manages, with each page's own access token and any
     * linked Instagram business account. Used by the page picker.
     *
     * @return array<int, array{id: string, name: string, category: ?string, access_token: string, instagram_business_account_id: ?string}>
     */
    public function fetchPages(string $userAccessToken): array
    {
        $data = $this->getJson((string) $this->config['pages_url'], $userAccessToken, [
            'fields' => 'id,name,access_token,category,instagram_business_account{id}',
        ]);

        $pages = [];
        foreach ((array) ($data['data'] ?? []) as $page) {
            if (!is_array($page) || !isset($page['id'], $page['access_token'])) {
                continue;
            }

            $pages[] = [
                'id' => (string) $page['id'],
                'name' => (string) ($page['name'] ?? ''),
                'category' => isset($page['category']) && is_string($page['category']) ? $page['category'] : null,
                'access_token' => (string) $page['access_token'],
                'instagram_business_account_id' => isset($page['instagram_business_account']['id'])
                    ? (string) $page['instagram_business_account']['id']
                    : null,
            ];
        }

        return $pages;
    }

    /** Instagram business account profile, read with the Page token. */
    public function fetchInstagramProfile(string $instagramBusinessAccountId, string $pageAccessToken): SocialProfile
    {
        $data = $this->getJson(
            'https://graph.facebook.com/v21.0/'.$instagramBusinessAccountId,
            $pageAccessToken,
            ['fields' => 'id,username,profile_picture_url']
        );

        return new SocialProfile(
            providerAccountId: (string) ($data['id'] ?? $instagramBusinessAccountId),
            name: isset($data['username']) ? (string) $data['username'] : null,
            username: isset($data['username']) ? (string) $data['username'] : null,
            avatarUrl: isset($data['profile_picture_url']) ? (string) $data['profile_picture_url'] : null,
        );
    }

    public function revokeToken(string $token): void
    {
        $url = $this->config['revocation_url'] ?? null;
        if (!is_string($url) || $url === '') {
            return;
        }

        try {
            Http::timeout(3)->delete($url, ['access_token' => $token]);
        } catch (Throwable) {
            // Best effort by contract.
        }
    }

    protected function parseProfile(array $data): SocialProfile
    {
        return new SocialProfile(
            providerAccountId: (string) ($data['id'] ?? ''),
            name: isset($data['name']) ? (string) $data['name'] : null,
            username: null,
            avatarUrl: isset($data['picture']['data']['url']) ? (string) $data['picture']['data']['url'] : null,
        );
    }

    private function graphTokenGet(array $params): array
    {
        try {
            $response = Http::timeout(15)->get((string) $this->config['token_url'], $params);
        } catch (Throwable) {
            throw SocialProviderException::short('Facebook did not answer the token request.');
        }

        return $this->requireSuccessJson($response, 'Facebook rejected the token request.');
    }
}
