<?php

namespace App\Domain\Content;

use App\Models\Campaign;
use App\Models\Post;

/**
 * Campaign JSON shape (Module 11 Phase 1 + Phase 2). generated_count
 * counts the drafts the job produced; approved_count counts posts
 * with approved_at set; published_count counts posts actually live
 * (the number the auto loop completes against). interval_hours /
 * next_run_at drive the Phase 2 auto loop; total_posts is null for
 * unlimited campaigns. No token is ever included.
 */
final class CampaignPresenter
{
    public static function toArray(Campaign $campaign): array
    {
        $campaign->loadCount([
            'posts',
            'posts as approved_posts_count' => fn ($query) => $query->whereNotNull('approved_at'),
            'posts as published_posts_count' => fn ($query) => $query->where('status', Post::STATUS_PUBLISHED),
        ]);

        return [
            'id' => $campaign->getKey(),
            'subject' => $campaign->subject,
            'total_posts' => $campaign->total_posts,
            'interval_hours' => $campaign->interval_hours,
            'next_run_at' => $campaign->next_run_at?->toIso8601String(),
            'status' => $campaign->status,
            'last_error' => $campaign->last_error,
            'social_account_ids' => array_values((array) ($campaign->social_account_ids ?? [])),
            'generated_count' => $campaign->posts_count,
            'approved_count' => $campaign->approved_posts_count,
            'published_count' => $campaign->published_posts_count,
            'created_at' => $campaign->created_at?->toIso8601String(),
        ];
    }
}
