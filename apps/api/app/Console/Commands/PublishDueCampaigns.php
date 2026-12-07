<?php

namespace App\Console\Commands;

use App\Jobs\GenerateAndPublishCampaignPostJob;
use App\Models\Campaign;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Dispatches the next auto post for due campaigns (Phase 2).
 *
 * Finds campaigns with status `active` and next_run_at <= now (UTC),
 * claims each one — the row is locked first, then next_run_at is
 * advanced by interval_hours FROM NOW (never from the old value, so
 * a long outage can never trigger a catch-up burst of posts) — and
 * dispatches GenerateAndPublishCampaignPostJob for it. A concurrent
 * run blocks on the lock and then sees next_run_at already in the
 * future, so the same slot is never dispatched twice.
 *
 * A campaign that already reached its total_posts limit is completed
 * here instead of dispatched (belt and braces next to the job's own
 * completion check).
 *
 * DEPLOYMENT NOTE: registered in the Laravel scheduler
 * (routes/console.php, every minute). Run the scheduler —
 *   php artisan schedule:work
 * or add a host entry, mirroring posts:publish-due:
 *   * * * * * php /path/to/apps/api/artisan campaigns:publish-due
 * and keep a queue worker running (QUEUE_CONNECTION=redis):
 *   php artisan queue:work
 */
final class PublishDueCampaigns extends Command
{
    protected $signature = 'campaigns:publish-due';

    protected $description = 'Dispatch the next auto post for campaigns whose interval has come due.';

    public function handle(): int
    {
        $dueIds = Campaign::query()
            ->where('status', Campaign::STATUS_ACTIVE)
            ->where('next_run_at', '<=', now())
            ->orderBy('next_run_at')
            ->pluck('id');

        $dispatched = 0;

        foreach ($dueIds as $campaignId) {
            // Claim: only the run that advances next_run_at owns the
            // slot. The row is locked first; a concurrent run blocks
            // here and then sees the slot is no longer due.
            $claimed = DB::transaction(function () use ($campaignId): bool {
                $campaign = Campaign::query()->whereKey($campaignId)->lockForUpdate()->first();

                if ($campaign === null
                    || $campaign->status !== Campaign::STATUS_ACTIVE
                    || $campaign->next_run_at === null
                    || $campaign->next_run_at->isFuture()
                ) {
                    return false;
                }

                // Already at the limit — complete instead of posting.
                if ($campaign->total_posts !== null
                    && $campaign->publishedPosts()->count() >= $campaign->total_posts
                ) {
                    $campaign->update([
                        'status' => Campaign::STATUS_COMPLETED,
                        'next_run_at' => null,
                    ]);

                    return false;
                }

                $campaign->update([
                    'next_run_at' => now()->addHours((int) $campaign->interval_hours),
                ]);

                return true;
            });

            if (!$claimed) {
                continue;
            }

            GenerateAndPublishCampaignPostJob::dispatch($campaignId);
            $dispatched++;
        }

        $this->line("Due campaigns: {$dispatched} dispatched.");

        return self::SUCCESS;
    }
}
