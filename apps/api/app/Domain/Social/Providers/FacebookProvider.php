<?php

namespace App\Domain\Social\Providers;

use App\Domain\Social\Data\PublishResult;
use App\Domain\Social\Data\SocialProfile;
use App\Domain\Social\Data\SocialTokens;
use App\Domain\Social\Exceptions\PublishFailedException;
use App\Domain\Social\Exceptions\SocialProviderException;
use App\Domain\Social\OAuth2Provider;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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

    /**
     * Publish to the connected Facebook Page (Modules 10 + 12, docs 7.2).
     *
     * Graph v21.0, Page token from the encrypted cast — decrypted
     * server-side only, never logged, never in a response.
     * - Video: POST {graph}/{page-id}/videos multipart
     *   {source: file, description: message, title, access_token}.
     *   A video is always the only media item, so it takes priority.
     * - One or more images: EACH image is uploaded unpublished first
     *   (POST {graph}/{page-id}/photos multipart
     *   {source, published: false, access_token}), then one feed post
     *   carries them all (POST {graph}/{page-id}/feed
     *   {message, attached_media: [{media_fbid}] (JSON), access_token}).
     * - Text-only: POST {graph}/{page-id}/feed {message, access_token}.
     * After a successful post the permalink is fetched
     * (GET {graph}/{id}?fields=permalink_url); when it is absent the
     * fallback is https://www.facebook.com/{id}.
     *
     * @throws PublishFailedException
     */
    public function publish(SocialAccount $account, Post $post): PublishResult
    {
        $pageId = $account->provider_account_id;
        $token = (string) $account->access_token;
        $message = (string) ($post->text ?? '');
        $base = rtrim((string) ($this->config['graph_base_url'] ?? 'https://graph.facebook.com/v21.0'), '/');

        $video = $post->video();

        if ($video !== null) {
            return $this->publishVideo($pageId, $token, $message, $video, $base);
        }

        $images = $post->images();

        if ($images !== []) {
            return $this->publishPhotos($pageId, $token, $message, $images, $base);
        }

        try {
            $response = Http::timeout(30)->asForm()->post($base.'/'.$pageId.'/feed', [
                'message' => $message,
                'access_token' => $token,
            ]);
        } catch (Throwable) {
            throw PublishFailedException::short('Facebook did not answer the publish request.');
        }

        $data = $this->requirePublishSuccess($response);
        $providerPostId = (string) ($data['id'] ?? '');

        if ($providerPostId === '') {
            throw PublishFailedException::short('Facebook did not return a post id.');
        }

        return new PublishResult($providerPostId, $this->permalink($providerPostId, $token, $base));
    }

    /**
     * Video post: one multipart upload to /{page-id}/videos, then the
     * permalink lookup. The title is the first 100 chars of the
     * message, or 'Socirova post' when there is no text.
     *
     * @param  array{path?: string}  $video
     *
     * @throws PublishFailedException
     */
    private function publishVideo(string $pageId, string $token, string $message, array $video, string $base): PublishResult
    {
        $path = (string) ($video['path'] ?? '');

        if ($path === '' || !Storage::disk('public')->exists($path)) {
            throw PublishFailedException::short('The attached video could not be found.');
        }

        $title = trim($message) !== ''
            ? mb_substr(trim($message), 0, 100)
            : 'Socirova post';

        try {
            // Videos can be up to 250 MB — a longer timeout than photos.
            $response = Http::timeout(300)
                ->attach('source', Storage::disk('public')->get($path), basename($path))
                ->asMultipart()
                ->post($base.'/'.$pageId.'/videos', [
                    'description' => $message,
                    'title' => $title,
                    'access_token' => $token,
                ]);
        } catch (Throwable) {
            throw PublishFailedException::short('Facebook did not answer the publish request.');
        }

        $data = $this->requirePublishSuccess($response);
        $providerPostId = (string) ($data['id'] ?? '');

        if ($providerPostId === '') {
            throw PublishFailedException::short('Facebook did not return a post id.');
        }

        return new PublishResult($providerPostId, $this->permalink($providerPostId, $token, $base));
    }

    /**
     * Multi-photo post: upload each image unpublished, then one feed
     * post carrying them all via attached_media. A single image goes
     * through the same sequence (Module 12) — the old direct
     * published=true photo post is gone, so the returned id is the
     * feed post id, not a photo id.
     *
     * @param  array<int, array{path?: string}>  $images
     *
     * @throws PublishFailedException
     */
    private function publishPhotos(string $pageId, string $token, string $message, array $images, string $base): PublishResult
    {
        $photoIds = [];

        foreach ($images as $image) {
            $path = (string) ($image['path'] ?? '');

            if ($path === '' || !Storage::disk('public')->exists($path)) {
                throw PublishFailedException::short('The attached image could not be found.');
            }

            try {
                $response = Http::timeout(60)
                    ->attach('source', Storage::disk('public')->get($path), basename($path))
                    ->asMultipart()
                    ->post($base.'/'.$pageId.'/photos', [
                        'published' => 'false',
                        'access_token' => $token,
                    ]);
            } catch (Throwable) {
                throw PublishFailedException::short('Facebook did not answer the publish request.');
            }

            $data = $this->requirePublishSuccess($response);
            $photoId = (string) ($data['id'] ?? '');

            if ($photoId === '') {
                throw PublishFailedException::short('Facebook did not return a photo id.');
            }

            $photoIds[] = $photoId;
        }

        try {
            $response = Http::timeout(30)->asForm()->post($base.'/'.$pageId.'/feed', [
                'message' => $message,
                // Graph expects attached_media as a JSON string, not
                // form-array fields.
                'attached_media' => json_encode(array_map(
                    fn (string $id): array => ['media_fbid' => $id],
                    $photoIds,
                )),
                'access_token' => $token,
            ]);
        } catch (Throwable) {
            throw PublishFailedException::short('Facebook did not answer the publish request.');
        }

        $data = $this->requirePublishSuccess($response);
        $providerPostId = (string) ($data['id'] ?? '');

        if ($providerPostId === '') {
            throw PublishFailedException::short('Facebook did not return a post id.');
        }

        return new PublishResult($providerPostId, $this->permalink($providerPostId, $token, $base));
    }

    /**
     * Fetch the permalink for a published object id. A failure here
     * must never fail the publish itself — the fallback URL still
     * opens the post on facebook.com.
     */
    private function permalink(string $providerPostId, string $token, string $base): string
    {
        try {
            $response = Http::timeout(15)->get($base.'/'.$providerPostId, [
                'fields' => 'permalink_url',
                'access_token' => $token,
            ]);

            $url = $response->json('permalink_url');
            if (is_string($url) && $url !== '') {
                return $url;
            }
        } catch (Throwable) {
            // Fall through to the fallback URL below.
        }

        return 'https://www.facebook.com/'.$providerPostId;
    }

    /**
     * @throws PublishFailedException
     */
    private function requirePublishSuccess(Response $response): array
    {
        if ($response->successful()) {
            $data = $response->json();

            return is_array($data) ? $data : [];
        }

        $data = $response->json();
        $error = is_array($data) ? ($data['error'] ?? null) : null;
        $code = is_array($error) ? (int) ($error['code'] ?? 0) : 0;
        $type = is_array($error) ? (string) ($error['type'] ?? '') : '';
        $status = $response->status();

        // Expired / invalid token: Graph codes 190 / 102, or an
        // OAuthException with HTTP 401/403. Exact stored wording:
        // 'Token expired — reconnect your account'.
        if (in_array($code, [190, 102], true)
            || ($type === 'OAuthException' && in_array($status, [401, 403], true))
        ) {
            throw PublishFailedException::tokenExpired();
        }

        $message = is_array($error) && isset($error['message']) && is_string($error['message'])
            ? $error['message']
            : 'Facebook rejected the post.';

        // The Graph message is stored truncated; it never contains the
        // token (the token is only ever sent, never echoed back).
        throw PublishFailedException::short($message);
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
