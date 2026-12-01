<?php

namespace App\Domain\Social\Providers;

use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\OAuth2Provider;

/**
 * YouTube via Google OAuth (YouTube Data API v3). The connected account
 * is the user's own channel (channels?part=snippet&mine=true); its id is
 * the channel id. Google returns a refresh token only because the
 * authorize URL requests access_type=offline + prompt=consent
 * (see config/social.php 'auth_params').
 */
class YouTubeProvider extends OAuth2Provider
{
    public function fetchProfile(string $accessToken): SocialProfile
    {
        $data = $this->getJson((string) $this->config['profile_url'], $accessToken, [
            'part' => 'snippet',
            'mine' => 'true',
        ]);

        return $this->parseProfile($data);
    }

    protected function profileFieldsParam(): string
    {
        return 'part';
    }

    protected function revocationForm(string $token): array
    {
        // Google's revoke endpoint takes only the token.
        return ['token' => $token];
    }

    protected function parseProfile(array $data): SocialProfile
    {
        $channel = is_array($data['items'][0] ?? null) ? $data['items'][0] : [];
        $snippet = is_array($channel['snippet'] ?? null) ? $channel['snippet'] : [];
        $thumbnails = is_array($snippet['thumbnails'] ?? null) ? $snippet['thumbnails'] : [];

        $avatar = null;
        foreach (['default', 'medium', 'high'] as $size) {
            if (isset($thumbnails[$size]['url']) && is_string($thumbnails[$size]['url'])) {
                $avatar = $thumbnails[$size]['url'];
                break;
            }
        }

        return new SocialProfile(
            providerAccountId: (string) ($channel['id'] ?? ''),
            name: isset($snippet['title']) ? (string) $snippet['title'] : null,
            username: isset($snippet['customUrl']) ? (string) $snippet['customUrl'] : null,
            avatarUrl: $avatar,
            metadata: isset($snippet['description']) ? ['description' => (string) $snippet['description']] : [],
        );
    }
}
