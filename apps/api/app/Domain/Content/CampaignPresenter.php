<?php

namespace App\Domain\Content;

use App\Models\Campaign;

/**
 * Campaign JSON shape (Module 11 Phase 1). generated_count counts the
 * drafts the job produced; approved_count counts posts with
 * approved_at set. No token is ever included.
 */
final class CampaignPresenter
{
    public static function toArray(Campaign $campaign): array
    {
        $campaign->loadCount([
            'posts',
            'posts as approved_posts_count' => fn ($query) => $query->whereNotNull('approved_at'),
        ]);

        return [
            'id' => $campaign->getKey(),
            'subject' => $campaign->subject,
            'total_posts' => $campaign->total_posts,
            'status' => $campaign->status,
            'last_error' => $campaign->last_error,
            'social_account_ids' => array_values((array) ($campaign->social_account_ids ?? [])),
            'generated_count' => $campaign->posts_count,
            'approved_count' => $campaign->approved_posts_count,
            'created_at' => $campaign->created_at?->toIso8601String(),
        ];
    }
}
