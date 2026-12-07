<?php

namespace App\Console\Commands;

use App\Models\WorkspaceUsageReservation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class AuditStaleAiReservations extends Command
{
    protected $signature = 'usage:audit-stale {--minutes=30}';
    protected $description = 'Alert on stale AI reservations; do not release unknown provider outcomes automatically.';

    public function handle(): int
    {
        $count = WorkspaceUsageReservation::query()
            ->where('status', 'reserved')
            ->where('created_at', '<', now()->subMinutes(max(1, (int)$this->option('minutes'))))
            ->count();

        if ($count) {
            Log::warning('Stale AI credit reservations require review', ['count' => $count]);
        }
        $this->line("Stale AI reservations: {$count}");
        return self::SUCCESS;
    }
}
