<?php

namespace App\Domain\Content;

use App\Models\Post;

/**
 * Post JSON shape (Module 10). No token is ever included — targets
 * expose only the provider result (provider_post_id/url) and the
 * short stored error.
 */
final class PostPresenter
{
    public static function toArray(Post $post): array
    {
        $post->loadMissing(['targets.socialAccount']);

        return [
            'id' => $post->getKey(),
            'workspace_id' => $post->workspace_id,
            'author_id' => $post->author_id,
            'text' => $post->text,
            'status' => $post->status,
            'scheduled_at' => $post->scheduled_at?->toIso8601String(),
            'published_at' => $post->published_at?->toIso8601String(),
            'media' => array_values((array) ($post->media ?? [])),
            'ai_generation_id' => $post->ai_generation_id,
            'campaign_id' => $post->campaign_id,
            'approved_at' => $post->approved_at?->toIso8601String(),
            'error' => $post->error,
            'publish_note' => $post->publish_note,
            'created_at' => $post->created_at?->toIso8601String(),
            'updated_at' => $post->updated_at?->toIso8601String(),
            'targets' => $post->targets->map(fn ($target): array => [
                'id' => $target->getKey(),
                'social_account_id' => $target->social_account_id,
                'provider' => $target->socialAccount?->provider,
                'account_name' => $target->socialAccount?->name,
                'status' => $target->status,
                'provider_post_id' => $target->provider_post_id,
                'provider_post_url' => $target->provider_post_url,
                'error' => $target->error,
                'published_at' => $target->published_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
