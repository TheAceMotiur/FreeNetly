<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('activity:prune')->daily();
Schedule::command('panel:host-run')->everyMinute()->withoutOverlapping();
Schedule::command('panel:collect-usage')->dailyAt('00:10');
Schedule::command('panel:renew-certificates')->dailyAt('03:00');
Schedule::command('panel:sync-certificates')->hourly();
Schedule::command('panel:enforce-limits')->dailyAt('06:00');
