<?php

namespace App\Domain\Social\Providers;

use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\OAuth2Provider;

/** LinkedIn (OAuth v2 + /v2/userinfo, OpenID Connect profile). */
class LinkedInProvider extends OAuth2Provider
{
    protected function parseProfile(array $data): SocialProfile
    {
        $name = isset($data['name']) && is_string($data['name']) ? $data['name'] : null;

        if ($name === null) {
            $given = $data['given_name'] ?? null;
            $family = $data['family_name'] ?? null;
            $name = trim(((is_string($given) ? $given : '').' '.(is_string($family) ? $family : ''))) ?: null;
        }

        return new SocialProfile(
            providerAccountId: (string) ($data['sub'] ?? ''),
            name: $name,
            username: null,
            avatarUrl: isset($data['picture']) && is_string($data['picture']) ? $data['picture'] : null,
            metadata: isset($data['email']) && is_string($data['email']) ? ['email' => $data['email']] : [],
        );
    }
}
