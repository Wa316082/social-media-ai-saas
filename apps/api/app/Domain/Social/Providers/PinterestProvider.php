<?php

namespace App\Domain\Social\Providers;

use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\OAuth2Provider;

/**
 * Pinterest (API v5). Token requests authenticate with HTTP Basic
 * (base64 client_id:secret). Pinterest v5 documents no revocation
 * endpoint, so revoke is a no-op (local disconnect still runs).
 *
 * VERIFY BEFORE GOING LIVE: GET /v5/user_account is documented to
 * return `username` and `profile_image` but no stable numeric user id,
 * so the username is used as provider_account_id here. If Pinterest
 * returns an `id` in practice, prefer it.
 */
class PinterestProvider extends OAuth2Provider
{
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
        $username = isset($data['username']) ? (string) $data['username'] : null;

        return new SocialProfile(
            providerAccountId: isset($data['id']) && is_string($data['id']) && $data['id'] !== ''
                ? $data['id']
                : (string) $username,
            name: $username,
            username: $username,
            avatarUrl: isset($data['profile_image']) ? (string) $data['profile_image'] : null,
        );
    }
}
