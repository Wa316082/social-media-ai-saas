<?php

namespace App\Console\Commands;

use App\Domain\Social\SocialConnectionService;
use App\Models\SocialAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Refreshes social tokens before they expire (Module 9).
 *
 * Every connected account whose access token expires within 24 hours
 * (or already expired but still has a refresh token) gets one refresh
 * attempt. A failure marks the row status=error + last_error — it never
 * deletes the account, so the customer can reconnect from the UI.
 *
 * DEPLOYMENT NOTE: this command is NOT registered in the scheduler.
 * Add `$schedule->command('social:refresh-tokens')->hourly();` (or a
 * daily run) to routes/console.php when the social module goes live.
 * Test accounts are skipped — their tokens are fake.
 */
final class RefreshSocialTokens extends Command
{
    protected $signature = 'social:refresh-tokens';

    protected $description = 'Refresh social account tokens expiring within 24 hours.';

    public function __construct(
        private SocialConnectionService $connections,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $candidates = SocialAccount::query()
            ->where('status', 'connected')
            ->where('is_test', false)
            ->whereNotNull('refresh_token')
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '<=', now()->addHours(24));
            })
            ->orderBy('id')
            ->get();

        $refreshed = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($candidates as $account) {
            // A null expires_at means the provider never gave an expiry
            // (e.g. some page tokens): nothing to refresh against.
            if ($account->expires_at === null) {
                $skipped++;
                continue;
            }

            try {
                $result = DB::transaction(fn () => $this->connections->refreshAccount($account->fresh()));
            } catch (Throwable) {
                $failed++;
                continue;
            }

            if ($result->status === 'connected' && $result->last_error === null) {
                $refreshed++;
            } else {
                $failed++;
            }
        }

        $skipped += SocialAccount::query()
            ->where('status', 'connected')
            ->where('is_test', true)
            ->count();

        $this->line("Social tokens: {$refreshed} refreshed, {$failed} failed, {$skipped} skipped.");

        return self::SUCCESS;
    }
}
