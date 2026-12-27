<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// New financial emails must become transactions without the user pressing
// anything (PRD FR-07). Polling is the fallback until Gmail Pub/Sub push lands.
Schedule::command('accountant:sync-emails')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->runInBackground();

// Renew Gmail Pub/Sub watch before Google's 7-day expiration (no-op until GMAIL_PUBSUB_TOPIC is set).
Schedule::command('accountant:gmail-watch-renew')
    ->dailyAt('03:15')
    ->withoutOverlapping(5)
    ->runInBackground();

// Refresh recurring bill estimates daily for users with in-app reminders enabled.
// Window 04:00-04:30 WIB absorbs DomaiNesia */8 cron drift; the command guards against duplicate daily runs.
Schedule::command('accountant:sync-recurring-bills')
    ->everyMinute()
    ->between('04:00', '04:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(5)
    ->runInBackground();
