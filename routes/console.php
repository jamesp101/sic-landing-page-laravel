<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Storage: orphaned files and expired pending uploads, once a day.
Schedule::command('storage:cleanup')->daily();

// Telemetry: daily totals of yesterday (and any day not yet rolled up), then raw page views past 90 days are pruned.
// Just after midnight in Manila, the zone telemetry days are counted in.
Schedule::command('sic:analytics-rollup')->timezone('Asia/Manila')->dailyAt('00:30');
