<?php

use App\Domain\Social\Providers\FacebookProvider;
use App\Domain\Social\Providers\InstagramProvider;
use App\Domain\Social\Providers\LinkedInProvider;
use App\Domain\Social\Providers\PinterestProvider;
use App\Domain\Social\Providers\TikTokProvider;
use App\Domain\Social\Providers\XProvider;
use App\Domain\Social\Providers\YouTubeProvider;

return [

    /*
    |--------------------------------------------------------------------------
    | Social OAuth providers (Module 9, docs Phase 7.1)
    |--------------------------------------------------------------------------
    |
    | Client secrets live here via env() only — never in Platform Settings
    | JSON (docs §9.3) and never in a log or an API response. A provider is
    | "configured" only when BOTH client_id and client_secret are present
    | and non-empty; an unconfigured provider answers 422 on connect and
    | never attempts a redirect to the provider.
    |
    | Redirect URIs are NOT stored per provider: every provider redirects
    | to {APP_URL}/api/v1/social-accounts/callback/{provider}, built at
    | runtime by SocialProviderFactory::redirectUri(). Register exactly
    | that URI in each provider app (see .env.example for the list).
    |
    | Endpoint versions pinned here (2026-12-01): Facebook Graph v21.0,
    | TikTok v2, Pinterest v5, LinkedIn v2 userinfo, X API v2, YouTube
    | Data API v3. If a provider has since moved its version, bump the
    | URLs here — the drivers read them from this config.
    |
    */

    'providers' => [

        'facebook' => [
            'label' => 'Facebook',
            'driver' => FacebookProvider::class,
            'client_id' => env('FACEBOOK_CLIENT_ID'),
            'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
            'authorization_url' => 'https://www.facebook.com/v21.0/dialog/oauth',
            'token_url' => 'https://graph.facebook.com/v21.0/oauth/access_token',
            'profile_url' => 'https://graph.facebook.com/v21.0/me',
            'profile_fields' => 'id,name,picture.type(large)',
            'pages_url' => 'https://graph.facebook.com/v21.0/me/accounts',
            'revocation_url' => 'https://graph.facebook.com/v21.0/me/permissions',
            // Graph base used by publishing (Module 10): /{page-id}/feed
            // for text, /{page-id}/photos for a single image.
            'graph_base_url' => 'https://graph.facebook.com/v21.0',
            'scopes' => ['pages_show_list', 'pages_read_engagement', 'pages_manage_posts'],
        ],

        // Instagram uses the SAME Facebook app / credentials as Facebook.
        // The connect flow goes through the Facebook Page picker and then
        // requires the picked Page to have a linked Instagram business
        // account — there is no standalone Instagram OAuth login here.
        'instagram' => [
            'label' => 'Instagram',
            'driver' => InstagramProvider::class,
            'client_id' => env('FACEBOOK_CLIENT_ID'),
            'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
            'authorization_url' => 'https://www.facebook.com/v21.0/dialog/oauth',
            'token_url' => 'https://graph.facebook.com/v21.0/oauth/access_token',
            'profile_url' => 'https://graph.facebook.com/v21.0/me',
            'profile_fields' => 'id,name,picture.type(large)',
            'pages_url' => 'https://graph.facebook.com/v21.0/me/accounts',
            'revocation_url' => 'https://graph.facebook.com/v21.0/me/permissions',
            'scopes' => [
                'pages_show_list',
                'pages_read_engagement',
                'pages_manage_posts',
                'instagram_basic',
                'instagram_content_publish',
            ],
        ],

        'linkedin' => [
            'label' => 'LinkedIn',
            'driver' => LinkedInProvider::class,
            'client_id' => env('LINKEDIN_CLIENT_ID'),
            'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
            'authorization_url' => 'https://www.linkedin.com/oauth/v2/authorization',
            'token_url' => 'https://www.linkedin.com/oauth/v2/accessToken',
            'profile_url' => 'https://api.linkedin.com/v2/userinfo',
            'revocation_url' => 'https://www.linkedin.com/oauth/v2/revoke',
            'scopes' => ['openid', 'profile', 'email', 'w_member_social'],
        ],

        'x' => [
            'label' => 'X',
            'driver' => XProvider::class,
            'client_id' => env('X_CLIENT_ID'),
            'client_secret' => env('X_CLIENT_SECRET'),
            'authorization_url' => 'https://twitter.com/i/oauth2/authorize',
            'token_url' => 'https://api.twitter.com/2/oauth2/token',
            'profile_url' => 'https://api.twitter.com/2/users/me',
            'profile_fields' => 'profile_image_url',
            'revocation_url' => 'https://api.twitter.com/2/oauth2/revoke',
            'scopes' => ['users.read', 'tweet.read', 'tweet.write', 'offline.access'],
        ],

        'pinterest' => [
            'label' => 'Pinterest',
            'driver' => PinterestProvider::class,
            'client_id' => env('PINTEREST_CLIENT_ID'),
            'client_secret' => env('PINTEREST_CLIENT_SECRET'),
            'authorization_url' => 'https://www.pinterest.com/oauth/',
            'token_url' => 'https://api.pinterest.com/v5/oauth/token',
            'profile_url' => 'https://api.pinterest.com/v5/user_account',
            // Pinterest v5 documents no token-revocation endpoint; the
            // driver therefore no-ops revoke (local disconnect still runs).
            'revocation_url' => null,
            'scopes' => [
                'user_accounts:read',
                'pins:read',
                'pins:write',
                'boards:read',
                'boards:write',
            ],
        ],

        'tiktok' => [
            'label' => 'TikTok',
            'driver' => TikTokProvider::class,
            'client_id' => env('TIKTOK_CLIENT_KEY'),
            'client_secret' => env('TIKTOK_CLIENT_SECRET'),
            // TikTok names the id parameter `client_key`, not `client_id`.
            'client_id_param' => 'client_key',
            'authorization_url' => 'https://www.tiktok.com/v2/auth/authorize/',
            'token_url' => 'https://open.tiktokapis.com/v2/oauth/token/',
            'profile_url' => 'https://open.tiktokapis.com/v2/user/info/',
            'profile_fields' => 'open_id,display_name,avatar_url',
            'revocation_url' => 'https://open.tiktokapis.com/v2/oauth/revoke/',
            'scopes' => ['user.info.basic', 'video.upload', 'video.list'],
        ],

        // YouTube connects through Google OAuth (Google Cloud project).
        'youtube' => [
            'label' => 'YouTube',
            'driver' => YouTubeProvider::class,
            'client_id' => env('GOOGLE_CLIENT_ID'),
            'client_secret' => env('GOOGLE_CLIENT_SECRET'),
            'authorization_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token_url' => 'https://oauth2.googleapis.com/token',
            'profile_url' => 'https://www.googleapis.com/youtube/v3/channels',
            'profile_fields' => 'snippet',
            'revocation_url' => 'https://oauth2.googleapis.com/revoke',
            'scopes' => [
                'openid',
                'profile',
                'email',
                'https://www.googleapis.com/auth/youtube.upload',
            ],
            // Google only returns a refresh token when offline access is
            // requested (and, for a re-connect, when consent is re-prompted).
            'auth_params' => [
                'access_type' => 'offline',
                'prompt' => 'consent',
                'include_granted_scopes' => 'true',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Dev-only test provider
    |--------------------------------------------------------------------------
    |
    | When true, a fake "Test Network" provider appears in the accounts
    | list and connects instantly with no external HTTP call. Gated exactly
    | like test payments (App\Support\TestSocialProvider::enabled()):
    | the flag must be true AND APP_ENV must be `local` or `testing`. A
    | true flag in production is silently OFF — the provider does not
    | appear and connect answers 404 there.
    |
    */
    'test_provider' => filter_var(env('SOCIAL_TEST_PROVIDER', false), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | OAuth state
    |--------------------------------------------------------------------------
    |
    | The callback state is an encrypted payload (Laravel encrypt()) that
    | lives ~10 minutes; its nonce is also stored in cache so a state can
    | only be redeemed once. Pending Facebook/Instagram page-picker
    | payloads share the same TTL.
    |
    */
    'state_ttl_minutes' => 10,
];
