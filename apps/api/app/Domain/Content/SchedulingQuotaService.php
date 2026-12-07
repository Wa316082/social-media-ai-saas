<?php

namespace App\Domain\Content;

use App\Models\Post;
use App\Models\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SchedulingQuotaService
{
    public function __construct(private MonthlyUsageGuard $guard) {}

    public function schedule(Post $post, CarbonInterface $at): Post
    {
        return DB::transaction(function () use ($post, $at): Post {
            // Lock ordering: Workspace first, then Post, same as creation.
            $workspace = Workspace::query()
                ->lockForUpdate()->findOrFail($post->workspace_id);
            $fresh = Post::query()->lockForUpdate()->findOrFail($post->id);

            if (in_array($fresh->status, [
                Post::STATUS_QUEUED, Post::STATUS_PUBLISHING, Post::STATUS_PUBLISHED,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Post cannot be rescheduled after publishing has begun.'],
                ]);
            }

            $this->guard->checkScheduledPosts($workspace, $at, $fresh->id);
            $fresh->update([
                'status' => Post::STATUS_SCHEDULED,
                'scheduled_at' => $at,
            ]);
            return $fresh->fresh(['targets.socialAccount']);
        }, attempts: 3);
    }
}
