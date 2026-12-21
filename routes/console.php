<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('panel:alerts')->hourly()->withoutOverlapping();
Schedule::command('panel:backup-schedule')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('panel:bandwidth')->hourly()->withoutOverlapping();
Schedule::command('panel:quota')->hourly()->withoutOverlapping();
Schedule::command('panel:backup-check')->dailyAt('03:40')->withoutOverlapping();
Schedule::command('panel:activity-prune --days='.(int) config('panel.activity_keep_days', 90))
    ->dailyAt('04:10')
    ->withoutOverlapping();
Schedule::command('panel:usage-snapshot')
    ->dailyAt('23:50')
    ->withoutOverlapping();
Schedule::command('panel:staging-prune')
    ->dailyAt('04:30')
    ->withoutOverlapping();
