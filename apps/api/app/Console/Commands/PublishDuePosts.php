<?php

namespace App\Console\Commands;

use App\Jobs\PublishPostJob;
use App\Models\Post;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Dispatches due scheduled posts (Module 10).
 *
 * Finds posts with status scheduled and scheduled_at <= now (UTC),
 * claims each one (scheduled → queued inside a transaction — the
 * update only succeeds for a row still scheduled, so a concurrent
 * run skips it) and dispatches PublishPostJob for it. Posts not yet
 * due are left alone.
 *
 * DEPLOYMENT NOTE: this command is NOT registered in the Laravel
 * scheduler (no server cron is assumed). Run it every minute from
 * the host scheduler — Windows Task Scheduler / Laragon, or cron:
 *   * * * * * php /path/to/apps/api/artisan posts:publish-due
 * and keep a queue worker running:
 *   php artisan queue:work
 */
final class PublishDuePosts extends Command
{
    protected $signature = 'posts:publish-due';

    protected $description = 'Dispatch the publish job for scheduled posts whose time has come.';

    public function handle(): int
    {
        $dueIds = Post::query()
            ->where('status', Post::STATUS_SCHEDULED)
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->pluck('id');

        $dispatched = 0;

        foreach ($dueIds as $postId) {
            // Claim: only the run that flips scheduled → queued owns it.
            // The row is locked first; a concurrent run blocks here and
            // then sees the status is no longer scheduled.
            $claimed = DB::transaction(function () use ($postId): bool {
                $post = Post::query()->whereKey($postId)->lockForUpdate()->first();

                if ($post === null || $post->status !== Post::STATUS_SCHEDULED) {
                    return false;
                }

                $post->update(['status' => Post::STATUS_QUEUED]);

                return true;
            });

            if (!$claimed) {
                continue;
            }

            PublishPostJob::dispatch($postId);
            $dispatched++;
        }

        $this->line("Due posts: {$dispatched} dispatched.");

        return self::SUCCESS;
    }
}
