<?php

namespace App\Domain\Social\Providers;

use App\Domain\Social\Data\PublishResult;
use App\Domain\Social\Exceptions\PublishFailedException;
use App\Domain\Social\Exceptions\PublishNotSupportedException;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Instagram connection remains Facebook Page-picker based.
 * Publishing is NOT Facebook Page publishing: it uses IG media containers.
 *
 * Scope of this driver: ONE public HTTPS image feed post.
 * Reels, carousels, stories and text-only IG posts fail closed.
 * Meta app approval and a real test IG professional account are required.
 */
class InstagramProvider extends FacebookProvider
{
    public function publish(SocialAccount $account, Post $post): PublishResult
    {
        $images = $post->images();

        if ($post->video() !== null || count($images) !== 1) {
            throw PublishNotSupportedException::forProvider(
                'Instagram (this format; only single-image feed posts are supported)'
            );
        }

        $url = (string) ($images[0]['url'] ?? '');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if (
            !filter_var($url, FILTER_VALIDATE_URL) ||
            parse_url($url, PHP_URL_SCHEME) !== 'https' ||
            !$host ||
            $host === 'localhost' ||
            str_ends_with($host, '.local') ||
            filter_var($host, FILTER_VALIDATE_IP)
        ) {
            throw PublishFailedException::short(
                'Instagram needs an image accessible from a public HTTPS URL.'
            );
        }

        $base = rtrim((string) ($this->config['graph_base_url']
            ?? 'https://graph.facebook.com/v21.0'), '/');
        $igId = (string) $account->provider_account_id;
        $token = (string) $account->access_token;

        try {
            $created = Http::timeout(30)->asForm()->post(
                "{$base}/{$igId}/media",
                [
                    'image_url' => $url,
                    'caption' => (string) ($post->text ?? ''),
                    'access_token' => $token,
                ]
            );
        } catch (Throwable) {
            // Transport outcome may be uncertain: DO NOT auto-retry publishing.
            throw new RuntimeException('Instagram container request outcome uncertain.');
        }

        if (!$created->successful() || !is_string($created->json('id'))) {
            throw PublishFailedException::short('Instagram rejected the media container.');
        }

        $containerId = $created->json('id');

        try {
            $published = Http::timeout(45)->asForm()->post(
                "{$base}/{$igId}/media_publish",
                [
                    'creation_id' => $containerId,
                    'access_token' => $token,
                ]
            );
        } catch (Throwable) {
            // A successful publication followed by a lost response is possible.
            // The job's uncertainty branch must not retry automatically.
            throw new RuntimeException('Instagram publication outcome uncertain.');
        }

        if (!$published->successful() || !is_string($published->json('id'))) {
            throw PublishFailedException::short(
                'Instagram did not confirm publication. Check the account before retrying.'
            );
        }

        $id = $published->json('id');
        $permalink = null;

        try {
            $details = Http::timeout(10)->get("{$base}/{$id}", [
                'fields' => 'permalink',
                'access_token' => $token,
            ]);
            if ($details->successful()) {
                $candidate = $details->json('permalink');
                $permalink = is_string($candidate) ? $candidate : null;
            }
        } catch (Throwable) {
            // A missing permalink must not turn a successful publish
            // into a second publication attempt.
        }

        return new PublishResult($id, $permalink);
    }
}
