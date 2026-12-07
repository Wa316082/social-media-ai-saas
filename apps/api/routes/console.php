<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Socirova production schedules. On multi-node deployments, use a shared
// cache (Redis) for scheduler locks and run schedule:run on ONE coordinator.

// Phase 2: the due-campaign check runs every minute and dispatches
// one auto post per due campaign (campaigns:publish-due). Run the
// scheduler with `php artisan schedule:work`, or add a host entry
// mirroring posts:publish-due:
//   * * * * * php /path/to/apps/api/artisan campaigns:publish-due
// A queue worker must also be running (QUEUE_CONNECTION=redis):
//   php artisan queue:work
Schedule::command('campaigns:publish-due')->everyMinute();

Schedule::command('posts:publish-due')->everyMinute()->withoutOverlapping(5);
Schedule::command('posts:dispatch-queued')->everyMinute()->withoutOverlapping(5);
Schedule::command('posts:audit-stuck --minutes=15')->everyFiveMinutes()->withoutOverlapping(5);
Schedule::command('social:refresh-tokens')->hourly()->withoutOverlapping(10);
Schedule::command('billing:subscriptions:expire')->hourly()->withoutOverlapping(10);
Schedule::command('billing:subscriptions:remind')->dailyAt('09:00')->withoutOverlapping(30);
Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::command('usage:audit-stale --minutes=30')->everyThirtyMinutes()->withoutOverlapping(5);
