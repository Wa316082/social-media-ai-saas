<?php

namespace App\Console\Commands;

use App\Jobs\PublishPostJob;
use App\Models\Post;
use Illuminate\Console\Command;

final class DispatchQueuedPosts extends Command
{
    protected $signature = 'posts:dispatch-queued {--limit=200}';
    protected $description = 'Re-dispatch queued posts after interrupted queue handoff. Jobs claim targets atomically.';

    public function handle(): int
    {
        $limit = min(1000, max(1, (int) $this->option('limit')));
        $count = 0;

        Post::query()
            ->where('status', Post::STATUS_QUEUED)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->each(function (int $id) use (&$count): void {
                PublishPostJob::dispatch($id);
                $count++;
            });

        $this->info("Queued post jobs dispatched: {$count}");
        return self::SUCCESS;
    }
}
