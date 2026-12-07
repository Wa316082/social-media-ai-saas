<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Models\PostTarget;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class AuditStuckPublishing extends Command
{
    protected $signature = 'posts:audit-stuck {--minutes=15}';
    protected $description = 'Report possibly published targets awaiting review; never republish uncertain outcomes.';

    public function handle(): int
    {
        $minutes = min(10080, max(1, (int) $this->option('minutes')));
        $cutoff = now()->subMinutes($minutes);

        $targetIds = PostTarget::query()
            ->where('status', PostTarget::STATUS_PUBLISHING)
            ->where('updated_at', '<', $cutoff)
            ->orderBy('id')
            ->limit(100)
            ->pluck('id')
            ->all();

        $postCount = Post::query()
            ->where('status', Post::STATUS_PUBLISHING)
            ->where('updated_at', '<', $cutoff)
            ->count();

        if ($targetIds !== [] || $postCount > 0) {
            Log::warning('Socirova publishing needs reconciliation', [
                'stale_post_count' => $postCount,
                'sample_stale_target_ids' => $targetIds,
                'cutoff_minutes' => $minutes,
            ]);
        }

        $this->line("Stale publishing posts: {$postCount}; sampled targets: ".count($targetIds));
        $this->warn('Do not retry uncertain targets without checking the external provider.');
        return self::SUCCESS;
    }
}
