<?php

namespace App\Console\Commands;

use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\WorkspaceSubscription;
use Illuminate\Console\Command;

final class ExpireWorkspaceSubscriptions extends Command
{
    protected $signature = 'billing:subscriptions:expire {--dry-run}';
    protected $description = 'Mark elapsed paid/trial subscription terms as expired; never revoke an unexpired term';

    public function handle(): int
    {
        $query = WorkspaceSubscription::query()
            ->whereIn('status', [
                WorkspaceSubscriptionStatus::Active->value,
                WorkspaceSubscriptionStatus::Trialing->value,
            ])
            ->whereNotNull('current_period_ends_at')
            ->where('current_period_ends_at', '<=', now());
        $count = $query->count();
        if ($this->option('dry-run')) {
            $this->info("Due to expire: {$count}");
            return self::SUCCESS;
        }
        // Atomic condition avoids changing a concurrently renewed term.
        $changed = $query->update([
            'status' => WorkspaceSubscriptionStatus::Expired->value,
            'ended_at' => now(),
            'updated_at' => now(),
        ]);
        $this->info("Expired subscriptions: {$changed}");
        return self::SUCCESS;
    }
}
