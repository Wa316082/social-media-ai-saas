<?php

namespace App\Domain\Social;

use App\Domain\Social\Contracts\SocialProvider;
use App\Models\SocialAccount;
use App\Support\TestSocialProvider;

/**
 * Builds drivers from config/social.php. The single source of truth for
 * provider order (the list endpoint renders providers in this order),
 * labels, and redirect URIs.
 */
final class SocialProviderFactory
{
    /** The 7 real providers, in the order the list endpoint returns them. */
    public const ORDER = SocialAccount::PROVIDERS;

    /** Redirect URI every provider app must register (see .env.example). */
    public static function redirectUri(string $provider): string
    {
        return rtrim((string) config('app.url'), '/')
            .'/api/v1/social-accounts/callback/'.$provider;
    }

    public static function isKnownProvider(string $provider): bool
    {
        return in_array($provider, self::ORDER, true)
            || ($provider === SocialAccount::TEST_PROVIDER && TestSocialProvider::enabled());
    }

    public static function isRealProvider(string $provider): bool
    {
        return in_array($provider, self::ORDER, true);
    }

    /** Null when the provider name is unknown (caller answers 404). */
    public static function make(string $provider): ?SocialProvider
    {
        if ($provider === SocialAccount::TEST_PROVIDER) {
            return TestSocialProvider::enabled() ? new TestSocialNetworkDriver() : null;
        }

        $config = config('social.providers.'.$provider);

        if (!is_array($config)) {
            return null;
        }

        $driver = $config['driver'] ?? null;

        if (!is_string($driver) || !class_exists($driver)) {
            return null;
        }

        return new $driver($config, $provider);
    }

    public static function label(string $provider): string
    {
        if ($provider === SocialAccount::TEST_PROVIDER) {
            return 'Test Network';
        }

        return (string) (config('social.providers.'.$provider.'.label') ?? ucfirst($provider));
    }

    public static function configured(string $provider): bool
    {
        if ($provider === SocialAccount::TEST_PROVIDER) {
            return TestSocialProvider::enabled();
        }

        return self::make($provider)?->configured() ?? false;
    }

    /** PKCE S256 challenge for a verifier (X requires it). */
    public static function pkceChallenge(string $codeVerifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
    }

    public static function pkceVerifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    }
}
