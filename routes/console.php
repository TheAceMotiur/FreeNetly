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
Schedule::command('panel:autossl')->hourly();
Schedule::command('panel:backups')->dailyAt('02:30');
Schedule::command('panel:lifecycle')->dailyAt('05:00');
Schedule::command('panel:prune')->weeklyOn(1, '04:00');
Schedule::command('panel:monitor --mail')->hourlyAt(20);
Schedule::command('panel:billing')->dailyAt('07:00');
Schedule::command('panel:deliverability')->dailyAt('04:30');
Schedule::command('panel:wp-audit')->dailyAt('05:10');
Schedule::command('panel:quarantine')->hourly();
Schedule::command('panel:watch')->everyThirtyMinutes();
Schedule::command('panel:mail-watch')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('panel:drift')->dailyAt('04:00');
Schedule::command('panel:backup-drill')->weeklyOn(1, '03:30');
Schedule::command('panel:mail-retry')->hourly();
Schedule::command('panel:cron-collect')->everyMinute()->withoutOverlapping();
Schedule::command('panel:uptime')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('panel:usage-digest')->monthlyOn(1, '08:00');
Schedule::command('queue:work --stop-when-empty --tries=3')->everyMinute()->withoutOverlapping();
