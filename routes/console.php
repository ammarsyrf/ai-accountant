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
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->runInBackground();
