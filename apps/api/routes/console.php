<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Phase 2: the due-campaign check runs every minute and dispatches
// one auto post per due campaign (campaigns:publish-due). Run the
// scheduler with `php artisan schedule:work`, or add a host entry
// mirroring posts:publish-due:
//   * * * * * php /path/to/apps/api/artisan campaigns:publish-due
// A queue worker must also be running (QUEUE_CONNECTION=redis):
//   php artisan queue:work
Schedule::command('campaigns:publish-due')->everyMinute();
