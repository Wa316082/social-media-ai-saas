<?php

namespace App\Domain\Social;

use App\Domain\Social\Contracts\SocialProvider;
use App\Domain\Social\Data\PublishResult;
use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\Data\SocialTokens;
use App\Domain\Social\Exceptions\PublishNotSupportedException;
use App\Domain\Social\Exceptions\SocialProviderException;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Generic OAuth 2.0 driver, driven by the provider's config/social.php
 * slice. Per-provider subclasses override only what differs (token auth
 * style, profile parsing, Facebook's long-lived exchange, X's PKCE).
 *
 * Provider HTTP errors are caught here and rethrown as
 * SocialProviderException with a short message — never a 500 leaking a
 * provider body, and never a secret in a log (tokens are never logged).
 */
abstract class OAuth2Provider implements SocialProvider
{
    public function __construct(
        protected array $config,
        protected string $key,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return (string) ($this->config['label'] ?? ucfirst($this->key));
    }

    public function configured(): bool
    {
        return is_string($this->config['client_id'] ?? null)
            && $this->config['client_id'] !== ''
            && is_string($this->config['client_secret'] ?? null)
            && $this->config['client_secret'] !== '';
    }

    public function requiresPkce(): bool
    {
        return false;
    }

    public function scopes(): array
    {
        return array_values((array) ($this->config['scopes'] ?? []));
    }

    public function authorizationUrl(string $state, ?string $codeChallenge = null): string
    {
        $query = array_filter([
            $this->clientIdParam() => $this->config['client_id'],
            'redirect_uri' => SocialProviderFactory::redirectUri($this->key),
            'response_type' => 'code',
            'scope' => implode(' ', $this->scopes()),
            'state' => $state,
        ], fn ($value): bool => $value !== null && $value !== '');

        foreach ((array) ($this->config['auth_params'] ?? []) as $name => $value) {
            $query[$name] = $value;
        }

        if ($codeChallenge !== null) {
            $query['code_challenge'] = $codeChallenge;
            $query['code_challenge_method'] = 'S256';
        }

        return (string) $this->config['authorization_url'].'?'.http_build_query($query);
    }

    public function exchangeCode(string $code, ?string $codeVerifier = null): SocialTokens
    {
        $form = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => SocialProviderFactory::redirectUri($this->key),
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
        ];

        if ($codeVerifier !== null) {
            $form['code_verifier'] = $codeVerifier;
        }

        return $this->parseTokens($this->tokenRequest($form, $this->tokenHeaders()));
    }

    public function refreshToken(string $refreshToken): SocialTokens
    {
        $form = [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
        ];

        return $this->parseTokens($this->tokenRequest($form, $this->tokenHeaders()));
    }

    public function fetchProfile(string $accessToken): SocialProfile
    {
        $query = [];
        if (!empty($this->config['profile_fields'])) {
            $query[$this->profileFieldsParam()] = $this->config['profile_fields'];
        }

        return $this->parseProfile($this->getJson((string) $this->config['profile_url'], $accessToken, $query));
    }

    /**
     * Default: publishing is not built for this provider. Only drivers
     * with a real publish implementation (Facebook) override this — a
     * target for any other provider therefore fails with an explicit
     * "not supported yet" instead of ever being marked published.
     */
    public function publish(SocialAccount $account, Post $post): PublishResult
    {
        throw PublishNotSupportedException::forProvider($this->label());
    }

    public function revokeToken(string $token): void
    {
        $url = $this->config['revocation_url'] ?? null;
        if (!is_string($url) || $url === '') {
            return;
        }

        try {
            Http::timeout(3)->asForm()->post($url, $this->revocationForm($token));
        } catch (Throwable) {
            // Best effort by contract: revocation never blocks disconnect.
        }
    }

    // -- extension points -------------------------------------------------

    protected function clientIdParam(): string
    {
        return (string) ($this->config['client_id_param'] ?? 'client_id');
    }

    /** Extra headers for token requests (e.g. Basic auth for X/Pinterest). */
    protected function tokenHeaders(): array
    {
        return [];
    }

    /** Form fields for a revocation request. */
    protected function revocationForm(string $token): array
    {
        return [
            'token' => $token,
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
        ];
    }

    protected function profileFieldsParam(): string
    {
        return 'fields';
    }

    /** Map a provider profile payload onto the normalised shape. */
    abstract protected function parseProfile(array $data): SocialProfile;

    // -- HTTP helpers ------------------------------------------------------

    /**
     * POST a form to the token endpoint. Throws SocialProviderException
     * with a short message on any failure; the provider body is never
     * surfaced and nothing secret is logged.
     */
    protected function tokenRequest(array $form, array $headers = []): array
    {
        try {
            $response = Http::timeout(15)->asForm()->withHeaders($headers)
                ->post((string) $this->config['token_url'], $form);
        } catch (Throwable) {
            throw SocialProviderException::short('The provider did not answer the token request.');
        }

        return $this->requireSuccessJson($response, 'The provider rejected the token request.');
    }

    /**
     * GET with a Bearer token. The access token is a header value only —
     * never a query parameter — except where a provider forces it
     * (Facebook revocation, which uses its own override).
     */
    protected function getJson(string $url, string $accessToken, array $query = []): array
    {
        try {
            $response = Http::timeout(15)->withToken($accessToken)->get($url, $query);
        } catch (Throwable) {
            throw SocialProviderException::short('The provider did not answer the profile request.');
        }

        return $this->requireSuccessJson($response, 'The provider rejected the profile request.');
    }

    protected function requireSuccessJson(Response $response, string $fallback): array
    {
        if (!$response->successful()) {
            throw SocialProviderException::short($this->providerErrorMessage($response) ?? $fallback);
        }

        $data = $response->json();

        if (!is_array($data)) {
            throw SocialProviderException::short($fallback);
        }

        return $data;
    }

    /** Pull a short human message out of a provider error payload, if any. */
    protected function providerErrorMessage(Response $response): ?string
    {
        $data = $response->json();

        if (!is_array($data)) {
            return null;
        }

        foreach (['error_description', 'error_message', 'message'] as $field) {
            if (isset($data[$field]) && is_string($data[$field]) && trim($data[$field]) !== '') {
                return $data[$field];
            }
        }

        if (isset($data['error']) && is_array($data['error']) && isset($data['error']['message']) && is_string($data['error']['message'])) {
            return $data['error']['message'];
        }

        if (isset($data['error']) && is_string($data['error']) && trim($data['error']) !== '') {
            return $data['error'];
        }

        return null;
    }

    protected function parseTokens(array $data): SocialTokens
    {
        if (!isset($data['access_token']) || !is_string($data['access_token']) || $data['access_token'] === '') {
            throw SocialProviderException::short(
                $this->providerErrorMessageFromData($data) ?? 'The provider did not return an access token.'
            );
        }

        return new SocialTokens(
            accessToken: $data['access_token'],
            refreshToken: isset($data['refresh_token']) && is_string($data['refresh_token']) ? $data['refresh_token'] : null,
            tokenType: isset($data['token_type']) && is_string($data['token_type']) ? $data['token_type'] : null,
            expiresIn: isset($data['expires_in']) ? (int) $data['expires_in'] : null,
            extra: $data,
        );
    }

    private function providerErrorMessageFromData(array $data): ?string
    {
        foreach (['error_description', 'error_message', 'message'] as $field) {
            if (isset($data[$field]) && is_string($data[$field]) && trim($data[$field]) !== '') {
                return $data[$field];
            }
        }

        return null;
    }
}
