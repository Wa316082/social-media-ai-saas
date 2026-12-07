<?php

namespace App\Domain\Content;

use App\Domain\Social\PublishingCapabilities;
use App\Models\Post;
use Illuminate\Support\Facades\DB;
use App\Models\PostTarget;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Post creation + scheduled_at handling (Module 10).
 *
 * Timezones: scheduled_at is stored in UTC. The API accepts ISO 8601
 * with an offset and converts it to UTC. A bare timestamp with NO
 * offset is never trusted as UTC — it is read in the workspace's own
 * timezone (workspace.timezone, default UTC) and then converted.
 */
final class PostService
{
    public function __construct(
        private MonthlyUsageGuard $usage,
    ) {}

    /**
     * Parse an ISO 8601 scheduled_at into UTC, or null.
     *
     * @throws ValidationException when the value is unparseable or not in the future.
     */
    public function parseScheduledAt(?string $value, Workspace $workspace): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        // Offset present (Z or ±HH:MM / ±HHMM)? Trust it. Otherwise read
        // the value in the workspace timezone — never bare UTC.
        $hasOffset = (bool) preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', trim($value));
        $timezone = $hasOffset ? 'UTC' : ($workspace->timezone ?: 'UTC');

        try {
            $at = Carbon::parse(trim($value), $timezone)->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'scheduled_at' => ['scheduled_at must be a valid ISO 8601 date.'],
            ]);
        }

        if ($at->isPast()) {
            throw ValidationException::withMessages([
                'scheduled_at' => ['scheduled_at must be in the future.'],
            ]);
        }

        return $at;
    }

    /**
     * Validate the target accounts and create the post + its targets.
     * The caller has already validated text/media/scheduled_at shape.
     *
     * @param  array<int, string>  $mediaPaths  stored paths from the media endpoint
     * @param  array<int, int|string>  $accountIds
     */
    public function createPost(Workspace $workspace, User $author, ?string $text, array $mediaPaths, array $accountIds, ?Carbon $scheduledAt): Post
    {
        // Entitlement first: a workspace without current access gets the
        // subscription message, not a silent draft.
        $this->usage->requireContentAccess($workspace);

        if (($text === null || trim($text) === '') && $mediaPaths === []) {
            throw ValidationException::withMessages([
                'text' => ['Provide text or at least one media item.'],
            ]);
        }

        $media = [];
        $imageCount = 0;
        $videoCount = 0;
        foreach ($mediaPaths as $path) {
            if (!is_string($path) || !str_starts_with($path, 'social-media/'.$workspace->public_id.'/')) {
                throw ValidationException::withMessages([
                    'media' => ['Each media item must be a path returned by the media upload endpoint for this workspace.'],
                ]);
            }

            if (!Storage::disk('public')->exists($path)) {
                throw ValidationException::withMessages([
                    'media' => ["Media file not found: {$path}"],
                ]);
            }

            // Kind is inferred from the extension, the same way the
            // media endpoint classifies the upload (mp4/mov/webm →
            // video, everything else → image).
            $kind = in_array(
                strtolower(pathinfo($path, PATHINFO_EXTENSION)),
                ['mp4', 'mov', 'webm'],
                true,
            ) ? 'video' : 'image';

            if ($kind === 'video') {
                $videoCount++;
            } else {
                $imageCount++;
            }

            $media[] = [
                'path' => $path,
                'kind' => $kind,
                'url' => Storage::disk('public')->url($path),
            ];
        }

        // One media type per post: at most 10 images, at most one
        // video, and a video must be the only media item.
        if ($imageCount > 10) {
            throw ValidationException::withMessages([
                'media' => ['A post can have at most 10 images.'],
            ]);
        }

        if ($videoCount > 1) {
            throw ValidationException::withMessages([
                'media' => ['A post can have at most one video.'],
            ]);
        }

        if ($videoCount === 1 && $imageCount > 0) {
            throw ValidationException::withMessages([
                'media' => ['A post can have a video or photos, not both.'],
            ]);
        }

        // Every account must belong to THIS workspace and be connected.
        // An id from another workspace is a 422 here (the post body
        // names it, so there is nothing to leak by 404ing it).
        $accounts = SocialAccount::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', $accountIds)
            ->get()
            ->keyBy('id');

        foreach ($accountIds as $id) {
            $account = $accounts->get((int) $id);

            if ($account === null) {
                throw ValidationException::withMessages([
                    'social_account_ids' => ["Social account {$id} does not belong to this workspace."],
                ]);
            }

            if ($account->status !== 'connected') {
                throw ValidationException::withMessages([
                    'social_account_ids' => ["Social account {$account->provider} ({$account->name}) is not connected."],
                ]);
            }
            PublishingCapabilities::assertCanPublish(
                $account,
                $imageCount,
                $videoCount
            );
        }

        // Serialize scheduling inside the workspace lock. Two concurrent
        // requests cannot both claim the last available monthly slot.
        return DB::transaction(function () use (
            $workspace, $author, $text, $media, $accounts, $scheduledAt
        ): Post {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            if ($scheduledAt !== null) {
                $this->usage->checkScheduledPosts($locked, $scheduledAt);
            }

        $post = Post::create([
            'workspace_id' => $workspace->getKey(),
            'author_id' => $author->getKey(),
            'text' => $text !== null && trim($text) !== '' ? $text : null,
            'status' => $scheduledAt !== null ? Post::STATUS_SCHEDULED : Post::STATUS_DRAFT,
            'scheduled_at' => $scheduledAt,
            'media' => $media !== [] ? $media : null,
        ]);

        foreach ($accounts->values() as $account) {
            PostTarget::create([
                'post_id' => $post->getKey(),
                'social_account_id' => $account->getKey(),
                'status' => PostTarget::STATUS_PENDING,
            ]);
        }

        return $post->fresh(['targets.socialAccount']);
        }, attempts: 3);
    }
}
